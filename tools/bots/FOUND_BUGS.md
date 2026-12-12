# Game findings from the bot harness

Found while building the harness and in the pilots (run `pilot`, 30 bots x 30 game days, and run `long60`, 10 bots x 60 game days; commits in `out/<run>/meta.json`). Nothing here is fixed. Each item says how sure it is. Items 1 to 6 are from round 1 (game 3.0.00); items 7 and 8 were traced to their source in round 2; items 9 to 13 are new in round 2.

To replay a bot exactly: runs are repeatable from the seeds, so run the same world again with the request log on and read `actions-<bot>.log`:

```
php tools/bots/run.php --run replay --fresh --worlds 3 --bots-per-world 10 --days 30 --jobs 1 --only w00 --action-log
```

(the same `--worlds`, `--bots-per-world` and code as the pilot give the same bots, seeds and play; `--days` can be lower to stop early).

## Bugs

### 1. fair.php line 86: PHP warning "Undefined array key 3" (and 4)

- What: the "This month's leaders" list prints a medal from a 3-item array (`$mk = ['🥇', '🥈', '🥉']`) for every row of `$top`, but `$top` can hold more than 3 rows. Rows 4 and 5 raise a warning and print no medal.
- Where: `game/fair.php` line 86 (`$mk[$i]`).
- Seen: 235 times in the pilot, all in world w00 (the world with the gardeners, where the fair got more than 3 entries), from game day 2 on. First rows of `out/pilot/w00/errors.csv`: bot 4 (gardener, lax, seed 1004) day 2 at 15:20; bot 2 (generalist, uncaring, seed 1002) day 3 at 07:20.
- Reproduce: have 4 or more gnomes (or townsfolk entries) in the month's fair, open `fair.php` with warnings shown.
- Sure: yes (read in the code, and the only PHP warning of the whole pilot).

### 2. The stop's act forms on here.php have no `action`, and here.php does not handle POST

- What: the forms for stop acts built by `local_form()` (`game/includes/local.php` line 56) have no `action` attribute. On `here.php` they are sent to `town.php` by script (`data-post` on the block, `assets/hubscene.js`). `here.php` itself has no POST handler. Without the script (or if it fails) the form posts to `here.php`, which shows the page again: no message, nothing done. Only the repair job form carries `action="/town.php"`.
- Seen: the bot's first try posted these forms to `here.php`; the game answered 200 with no message and no effect.
- Reproduce: on `here.php` at a village, submit an act form with JavaScript off.
- Sure: yes for the behaviour. Low weight if the page is script-only by design.

## Speed

### 3. Every logged-in page decodes about 7 MB of trail map JSON

- What: `trail_authored_all()` (`game/includes/trail_art.php` line 199) loads `includes/data/trail_maps.json` and `includes/data/trail_maps/*.json` (about 7 MB) with `json_decode` and validates every route, once per request. The nav dock calls it on every page (`dock_now()` -> `sights_v2_area_count()` -> `sights_v2_area_slugs()`, `game/includes/trail_sights_v2.php` line 347), and `here.php`, `town.php`, `jobs.php`, `gnome.php?tab=today` reach it by other paths too.
- Measured on this machine (PHP 8.3 CLI, opcache on, fresh process per request): `garden.php`, `inventory.php`, `adventure.php` 125 to 135 ms per page as the game is; 22 to 27 ms with the dock off or with the decoded maps kept in a PHP array file. About 105 ms of every page is this one load.
- The harness keeps the decoded maps in a PHP file in its world copies for this reason (`lib/prep.php`).
- Sure: yes (timed before and after).

### 4. town.php and here.php stay slow after that

- `here.php` about 97 ms and `town.php` about 79 ms per page in the pilot (after the fix of item 3 in the copy), against 30 to 40 ms for other pages. One sampled profile of `town.php?hub=1` showed most of the time in `npc_now()` -> `npc_cw_overlay()` -> `npc_cw_covering()` -> `npc_cw_shop_cover()` (`game/includes/npc_clockwork.php` line 392), which runs queries per shop and per villager.
- Sure: the timings yes; the cause is from one sampling run, not studied further.

## Rules that look odd (for a person to judge; not counted as bugs)

### 5. Sleeping after 06:00 sets the gnome's clock back (round 1; the rule was changed in commit 395bf488, see the note under item 6)

- What: `game_sleep()` (`game/includes/game_clock.php` line 131) always sets `game_day + 1` and minute 06:00. A gnome that stays up past 06:00 without sleeping (minute 1800 or more on the same game day) and then sleeps lands on the 06:00 it has already passed: the sleep costs no game time (or less than none) and fills its energy.
- Seen: `out/pilot/w01/days.csv`, bot 14 (fighter, uncaring, seed 1014), day 9: 2 sleeps, `bed_minutes` -30. In the pilot 4 bot-days have negative `bed_minutes` and 44 more have a night's sleep of under 2 hours (uncaring bots going to bed between 04:00 and 05:40), each waking with full energy.
- Price paid: the tired surcharge on actions after 22:00 (10% per hour, by 05:00 it is +80%).
- Sure: the clock arithmetic yes. Whether it matters is a design call.

### 6. Naps have no limit

- What: `game_nap()` (`game/includes/game_clock.php` line 149) gives 40% of full energy for 2 game hours, any number of times a day, with no surcharge. A bot with nothing it can afford naps and goes on.
- Seen: about 5 naps per bot per game day in the pilot against 1 sleep (`sleep:home_nap`, `sleep:bench_nap` in `coverage.csv`; columns `naps` and `energy_gained` in `days.csv`). A day holds far more energy than one bar.
- Sure: yes as a fact of the rules; whether it is wanted is a design call. It shapes every energy number in the bot data.

### Note on items 5 and 6 after commit 395bf488 ("Sleep rules: naps shrink through the day, a short night gives less")

The round 2 pilot ran on the new rules. The bots assume no rule; this is what the game's replies gave them (900 bot-days, `rest_log` in `days.csv`):

- Naps: the first nap of a game day gave 14.7 energy on average, the second 7.0, the third and every later one 3.2 to 3.8 (878, 818, 613, 445, 284, 168, 85, 34 naps counted for nap 1 to 8). No nap was refused. Bots still nap 2.7 (strict), 4.8 (lax) and 3.6 (uncaring) times a day, because a nap that gives 3 energy for 2 hours is still the only thing left to do when the bar is empty in the afternoon.
- Sleep by bedtime hour (energy gained, average): 21:00 40.8, 22:00 46.1, 23:00 35.3, 00:00 18.9, 01:00 14.4, 02:00 18.3, 03:00 0.5, 04:00 0.0. So the late-bed rule bites as written.
- New pattern: 211 of 898 sleeps began between 18:00 and 20:00 and 123 between 10:00 and 18:00 (bots with an empty bar and nothing they can afford go to bed in daylight and wake at 06:00). Whether a player would do that is another matter; it shows that after two naps the day holds little more energy.
- An uncaring bot in the 60-day world stayed up through the night on naps: 8 or 9 naps in a row at +8 each (10% of its bar every 2 hours), then a sleep at 18:36 the next day that gave 0. Ten naps of 10% are a full bar: for a gnome that never sleeps, the nap rule is still a way round the night. (`out/long60/w00/days.csv`, bot 2, days 43 to 45.)

### 7. Three Almanac milestones pay at once on a new gnome's first check: 1,150 Petals and 12 Rich Loam (balance finding; source found in round 2)

- What: `check_milestones()` (`game/includes/almanac.php` line 85) pays every page-count milestone the gnome has reached and not yet been paid for, through `give_petals`. It is called from `win_fight`, `arrive` and `almanac_after_harvest`. A new gnome starts with 46 Almanac pages already (46 to 57 right after joining in the bot worlds). So the first three page milestones are all due almost at once: "First pages" (10 pages: 100 Petals, 2 Rich Loam), "Budding botanist" (25 pages: 300 Petals, 4 Rich Loam) and "Half a shelf" (50 pages: 750 Petals, 6 Rich Loam). The first check after page 50 pays all three in one request: 1,150 Petals and 12 Rich Loam. "Field naturalist" (100 pages: 2,000 Petals, 10 items) follows later.
- Seen: every bot, day 0 or 1, inside the request that ended its first won fight, its first arrival or its first harvest (search an action log for `dP+115`).
- Why it may matter: the milestones are meant as steps, but the first 50 pages are given at the start, so the three rewards are a starting gift of 1,150 Petals (a new gnome starts with far less). Either the thresholds should sit above the starting page count or the start pages should not count.
- Effect on the data: `petals_in_by` in `days.csv` books it under the action that triggered the check (`fight`, `road` or `garden`) on that day.
- Sure: yes (read in the code; amounts match the logs).

### 8. Petals and XP that arrive on a plain page view: the functions that pay (source found in round 2)

Traced with the harness's pay trace (`GVB_TRACE_PAY=1`, see README: every `UPDATE users` that changes Petals or XP is logged with the request and the call chain; 10 bots x 12 days). On a GET, with nothing done by the gnome, these pay:

- `hollow_goal_settle()` (`game/includes/hollow_goals.php`), reached through `hollow_goal_settle_flash()` in `today_social_prepare()` when `gnome.php` (Today) or `festival.php` is opened: 150 to 300 Petals and 20 to 40 XP per settled Hollow goal. 19 times in the trace run, 4,350 Petals.
- `settle_shows()` on `show.php` (prizes up to 1,000 Petals; 5 to 30 XP through `game/includes/contests.php` line 94). This is the round 500 / 1,000 sums of the first pilot.
- `stop_stamp()` (`game/includes/here_view.php` line 828) -> `stop_sets_check()` -> `stop_grant()` (`game/includes/stop_pass.php`) when `here.php` is opened: stamp-set rewards of 100 to 250 Petals and 20 to 40 XP.
- `settle_races()` on `race.php` (34 Petals seen).
- `maybe_random_event()` (`game/includes/events.php` line 47), called from `game/includes/layout.php` line 42 on every page load that is not a POST (and not during the tour): about 1 page view in `event_chance` (default 150), at most `event_daily_max` (3) a day, at least `event_cooldown_minutes` (120) apart. An "instant" event applies its effect at once through `apply_event_effect()`: Petals, items, energy, or XP (`xp:2`, `xp:3`, `xp:5`, `xp:8`, `xp:10`; the "landmark" effect is +5 XP). This is the likely source of the "+2 / +5 XP between two page loads at a village with nothing done" that the CI check `tests/repair_needs.sh` ("resend: nothing more taken or paid") sees: its `curl here.php` between the two state reads is a page view that can roll an event. I did not run that test; to confirm, read the game's `xp_log` table (columns day, user_id, source, xp) before and after, or set `event_chance` high / `event_daily_max` 0 in the test install and see the flake go.
- All of these are settlements of something earned earlier, paid on the next view, except the random event, which is a gift of the view itself. None looks like a bug; they matter for tests that compare XP or Petals across a page load.
- In `days.csv` these are booked under the source `view` (`petals_in_by`, `xp_by`).

## New in round 2

### 9. Alchemy: "Hide Binding II" shows as makeable, then fails with "Something changed while you were making it. Nothing was used."

- What: the recipe (id 317 in a fresh install, potions) needs `{"rare-hide": 1, "any-hide": 3, "beeswax": 1}`. The "any-hide" family includes the rare hides (`part_family_items()` in `game/includes/parts.php` line 42 returns common and rare ones; `rare-` only the rare ones). `craft_stock()` / `craft_fit()` (`game/includes/crafting.php`) count each ingredient line on its own, so a gnome with 1 rare hide and 2 common hides passes both lines (1 rare; 3 of any) and the card says it can be made. `craft()` then takes the rare hide for the first line, and `craft_take()` for the second line finds only 2 left (its list of stacks was read before the first take), fails, and the whole craft is rolled back. The message built after the rollback finds nothing missing (same double count), so the player is told "Something changed while you were making it. Nothing was used." and can press the button again for ever.
- Where: `game/includes/crafting.php` `craft_stock()` line 234, `craft_take()` line 262, `craft()` line 318 and the `$short` message at line 357.
- Seen: 78 times in the pilot under `alchemy:make` (see `refusals.csv`), only by bots that know recipe 317; it is the only recipe in the install with a `rare-` and an `any-` line of the same family.
- Reproduce: learn Hide Binding II, hold exactly 1 rare hide, 2 common hides and 1 beeswax, press make.
- Sure: the double count is read in the code and fits every case seen; I did not single-step one failing request.

### 10. Fights off the road are not held back by energy; a fighter is level 20 after 12 game days

- What: one wander off the road costs its start energy, then `deeper` goes on step after step and nearly every step is a fight. A fight costs no energy. So the number of fights in a game day is bounded by game time and health only.
- Seen: pilot, the three fighters (`out/pilot/w01/days.csv`, bots 12, 13, 14): level 10 to 12 on day 5, level 19 to 21 on day 12, level 26 to 35 on day 20, level 34 to 46 on day 29. A fighter wins 30 to 85 fights a game day on 60 to 300 energy (day 20, the lax fighter: 84 fights won, 175 energy used, 40,303 XP in one day). In 30 days the three won 4,251 fights and lost 28. Every other bot ended the 30 days at level 10 to 20. Of all XP in the pilot, 1.59 million of 1.76 million came from fights.
- XP by source in the pilot's game databases (`xp_log`): fighting is by far the largest source for every role, also for the gardener and the cook while they level.
- Why it may matter: a player who only wanders and fights levels several times faster than any other way of playing, on a handful of energy a day. Sleep and naps (the energy rules) hardly touch this loop.
- Sure: the numbers yes; whether it is wanted is a design call.

### 11. The `expeditions` table grows without bound (25 KB per gnome per game day)

- What: every finished trip stays in `expeditions` with its log and encounter JSON. In the 60-day world (10 bots) the table was 15 MB of a 23 MB database at day 60 (`dbstat`), and the database grew in a straight line, about 0.3 MB per game day for 10 gnomes.
- Effect: for the bot run, about 650 MB per 20-bot world at day 1000 if the line holds (see README, disk). For the live game: the table is the bulk of the database after two months of play.
- Sure: measured to day 60; the line beyond that is a guess.

### 12. Shops restock only when somebody opens the shop page

- What: `shop_restock()` (`game/includes/world.php` line 108) is called from one place, the page view of `game/shop.php` (line 105, after the POST branch has redirected). A buy or sell POST alone never restocks. This is fine for people (they always open the page), and a note for tests and tools: a client that only posts sees every shelf stay as the install left it (most rows start at 0).
- How it was found: a round 2 speed shortcut of the harness posted to shops without loading the page; after 60 days `shops.last_restock` was still NULL for all 45 shops and 112 of 116 rows of Twigg's Seed Emporium were at 0. The harness now opens the shop page on every visit.
- Sure: yes (read in the code, seen in the data).

### 13. Places behind the Warden's doors: every ruin, and so every landmark repair, needs both tier 2 Seals

- What: with Seals on, every area of tier 3 and above is closed until the gnome holds the Maizehollow and Mistmoor Seals (Standing 78 of 100 in each). Ruins are never in the start area (`ensure_ruins()`, `game/includes/rebuild.php` line 48) and in the installed world all 21 ruined havens, wonders and delves lie in areas of tier 3 and above. So Wren's landmark repairs, their Founder plaques and the "repair" row of Standing in the outer areas cannot start before two Seals.
- Seen: 178 refused road starts in the pilot ("The Warden: This door needs the Maizehollow and Mistmoor Seals"). No bot holds a Seal after 30 days (30 bots) or 60 days (10 bots). Best Standing (`holdings.csv`): 32.2 of 100 in the start area at day 30 and 34.5 at day 60; 19.8 and 15.0 in the two tier 2 areas at day 30, 18.1 and 19.5 at day 60. The bots do not aim for Standing, so this is the pace of ordinary play, and it flattens: without a plan for Standing the bots will spend the whole long run in the three tier 1 and 2 areas.
- Why it may matter: Standing itself has a "Wren's Repair" row worth 15 points. If that row in the tier 1 and 2 areas is fed by stop repair jobs, fine; if it needs landmark ruins, it cannot be earned there at all. I did not check which.
- Sure: the gate and the places yes (read from the database and the Warden's replies); the pace toward a Seal is what the bots did without aiming for it.
- Round 3 answer to the open point: the "Wren's Repair" row is fed by the stages of Wren's journey chapters of the area (15 x stages handed in / stages of the area's chapters), not by landmark ruins, so it can be earned in the tier 1 and 2 areas. Each tier 2 area also has its own delve and lair. With a plan the Seals are reachable: see item 18.

## New in round 3

### 14. Why no bot had an axe: hatchet, axe and rock-pick are sold in one shop only, at the hub (a harness gap, not a wall)

- What: the hatchet (70 Petals), the woodcutter's axe (270), the rock-pick (70) and wood-chips are on the shelf of one shop only: shop 15 "Twigg's Seed Emporium" at Mossbottom (location 242, kind hub). Hub shops can be used from anywhere (`shop_reachable()`), but the bots of rounds 1 and 2 only opened the shops of the place they stood in and never stood at the hub. So shop 15 was never opened, never restocked (item 12) and no bot ever saw a tool. No level or quest gate was found on buying the tools.
- Fixed in the harness (`gvb_hub_buy`, `gvb_plan_tools`, `gvb_pantry_plan` in `lib/plan.php`): the bots now open the hub shop from where they are.
- The Pantry itself costs 600 Petals and 4 Timber Planks (`pantry_materials`). A plank is 2 birch or pine logs, 1 oak log or 2 driftwood at the building table (no workshop needed). The three home villages are grassland, where a hatchet gathers birch. With the plan a cook buys the hatchet, cuts the logs next to home and adds the Pantry within a week of deciding to (numbers in the README, round 3).
- For a person to judge: nothing in the game tells a new player where the hatchet is sold. A player who never opens Twigg's shelf from the map has no way to planks, stone, the Pantry or the journey's building stages.

### 15. Sleep numbers of round 2 checked against the rule: no bug

- Rule in the code (`game/includes/game_clock.php`, `gclock_sleep_pct()` and `game_sleep()`): share = place share (bed 100, bench 30) x night share (minutes left until 06:00 / 360; 100 for bed at or before 00:00); energy becomes `max` when the share is 100, else `max(energy, floor(max x share / 100))`. That is the floor rule the owner described.
- Round 2's "46 at 22:00, 19 at 00:00, 0.5 at 03:00" were mean energy gained, not the share: the bots that went to bed late simply had more energy left.
- Round 3 records every sleep in `sleeps.csv`: energy before, the sentence the game showed (and the "about N% of a full rest" in it), energy after, the least the floor rule allows, and `ok` or `LOW`. Result over the round 3 runs is in the README (round 3): no `LOW` row.
- One `LOW` row in 1,500 sleeps of the long test world (run `seal120`, bot 1, mender, seed 7001, day 33, paid inn bed at 21:55): energy 101 of 100 before the sleep, 100 after. The gnome was over its full energy (a meal or a bonus had lifted it above the maximum) and a full night sets energy to the maximum, so the one point above it was lost. Against "never lowered" this is a deviation of one point in a corner case; for a person to judge.
- One thing a player may not expect (rule as written, not a bug): paying for the inn's bed with chores moves the bedtime later by the length of the chores, so "chores at 22:35" is a short night ("about 73% of a full rest", pilot world 2, bot 20, seed 1020, day 9: energy 0 -> 18 of 25). Every sleep before midnight that did not fill the gnome was of this kind.

### 16. Fight search depth: a cheaper search costs the fighters a third of their fights

- Measured on one world (pilot world 1 resumed from day 30 for 6 days: 2 explorers, 3 fighters, 3 menders, 2 traders), same seeds, switch `GVB_LOOK_MAX`.
- Off (the fight policy as in `tests/pfboard_tune_v1.php`, every placement played out): fighters 1,068 won, 0 lost (100%); 22.1 s per bot-day; a fight move 32 ms.
- `GVB_LOOK_MAX=8` (only the 8 best placements by the chain score are played out): fighters 716 won, 18 lost (97.5%); 15.3 s per bot-day; a fight move 19 ms. The win rate hardly moves, but after three losses a bot stops fighting for the day, so the fighters fought a third less and gained a third less XP (610,000 against 917,000).
- Decision: the default stays off; it would change what the bots reach. The switch is there (`GVB_LOOK_MAX=N`).

### 17. BUG: handing in a journey stage crashes for chapters with a "road lit" task: `Call to undefined function on_road()` in `journey_v2.php` line 276

- What: `POST journey.php do=hand_in ch=29` (Mistmoor, chapter n4; the button "hand in" on `jobs.php?t=journey`) ends in a PHP fatal error: `Call to undefined function on_road() in /includes/journey_v2.php:276`, called from `journey_v2_eval()` <- `journey_v2_check()` <- `journey_v2_status()` <- `journey_status()` <- `journey_hand_in()` <- `journey.php` line 14. The player gets an error page; nothing is handed in.
- Why: the `raise` task with a `lit:NN` spec (`game/includes/journey_v2.php` lines 274 to 278) loads `seals.php` and then calls `on_road()`, which lives in `game/includes/roads.php`. `seals.php` loads `roads.php` only inside two of its functions, and `journey.php` does not load it either. Pages that happen to have loaded `roads.php` before (Wren's page in the book) do not crash, which is why it is not seen there.
- Which chapters: every chapter with a task `raise|lit:NN` in `game/includes/data/journey_chapters.txt` (the Maplewold's m7 "The lighting" and the last chapter of the other areas; chapter id 29 in the test world).
- Seen: run `seal120` (seed base 7000), bot 0 (explorer, seed 7000) on days 28, 31, 32, 33, 45, 46, 47 and bot 5 (explorer, seed 7005) on days 38 and 39; `out/seal120/w00/errors.csv`.
- Reproduce: as a gnome who has opened the last Mistmoor chapter, post `do=hand_in&ch=<that chapter's id>` to `journey.php` (or press its hand-in button on the Jobs page, tab Journey).
- Fix idea (not done, game code): `require_once __DIR__ . '/roads.php';` next to the `seals.php` line in that branch.
- Sure: yes for the crash and its cause (stack trace and code read). Whether the same chapter can still be finished through another page was not tried.

### 18. Standing and the Seals: reachable with a deliberate plan, but late (first Seal day 72 to 101, both Seals day 131), and nearly every row is needed

- The budget (`game/includes/seals.php`): a Seal needs Standing 78 of 100 in the area. The rows: lamps lit 14, lamps raised 10, hearth 6, Wren's Repair 15, places found 10, townsfolk friend 5, stop threads 5, errands 5, crops grown 5, seedbed 6, flowers 4, delve 5, lair 5, Almanac pages 5. The seedbed row is always 0 (a TODO in the code), so 94 can be reached and a gnome may miss at most 16 points. No single activity gets there: the gnome must light lamps (adopt road villages and build them up), hand in most of Wren's stages, find all the places, clear the delve and beat the lair boss, grow the area's crops and flowers at home, and do the village errands.
- Test world: run `seal120` (seed base 7000, 10 bots: explorer, mender, townsfolk, generalist, cook, each strict and lax; 150 game days; the plan code changed at days 40, 70, 90, 120, 130 and 140 of this run, so the days below are an upper bound for the final plan). Result:
  - Maizehollow Seal: mender (lax) on day 72 with Standing 78.5; mender (strict) on day 101 with 81.5.
  - Mistmoor Seal: mender (strict) on day 131 with 80.8. That bot then held both Seals, stood in a tier 3 area the same day (Brinewick, Olivewhistle Shore), took on a landmark repair on day 140 (Olive Press Piazza; a second one, Goat Path Vineyards, after it), handed in a first stage on day 141 and worked a clearing day on day 146. No repair was finished by day 150.
  - No other bot held a Seal by day 150. Best Standing at day 149, Maizehollow / Mistmoor: generalist (lax) 75.0 / 58.1, generalist (strict) 71.8 / 55.0, explorer (strict) 69.8 / 34.0, townsfolk (lax) 68.4 / 5.5, explorer (lax) 60.5 / 39.8, townsfolk (strict) 56.3 / 39.0, the mender (lax) 78.5 / 60.7; the cooks (no plan) 42.1 and 33.6.
- Pace by row, as the bots met it (a bot with the plan from level 12, which the plan roles reach around day 12 to 20):
  - Lamps lit (14) and raised (10): 2 of the 4 road villages of an area must be lit. Adopting costs 300 Petals and a stamp at the stop; tier 1 asks for Timber Planks, Dressed Stone and one local material of the area (red ochre or laterite clay in Maizehollow, sphagnum or cottongrass in Mistmoor). First adoption day 15 to 24, first lamp lit day 30, second day 40, later ones day 74 and 107. The lamps are shared: a lamp lit by one gnome counts for all, so ten bots in one world help each other, and one gnome alone would need longer.
  - Wren's Repair (15): 15 chapters in the two areas, each with stages that ask for planks, stone, rope and meals. First stage handed in on day 15 to 40; the row was full in Maizehollow for six bots by day 119. Rope is not sold in any shop and its raw things (cottongrass, cattail root, coir fibre) do not grow in Maizehollow; meals need a Kitchen at home and a Meal or Feast recipe (a snack does not count). Both held the menders up for weeks until the plan knew them.
  - Places found (10): all of an area's places, found by wandering off the road; 10 of 10 around day 60 to 110.
  - Delve (5) and lair (5): need one clear each. With the roles' own fight policies the bots were knocked out; with the careful policy inside delves and lairs the first clear came on day 40 (delve) and 40 to 80 (lair boss), for bots of level 20 and up.
  - Folk (15), garden (9 of 15), pages (5): come with ordinary play in the area in about 60 to 100 days; the crops and flowers of the area must be grown at home, a trip per week.
- What this means for the long runs: with 20 bots per world on mixed roles, expect the first Maizehollow Seal near day 70 to 100 and both Seals near day 130 for the menders, later or never (inside 150 days) for explorer, generalist and townsfolk. Run A (150 days) will show a handful of Seals and very little tier 3 play; tier 3 and landmark repairs are a matter for run B (1000 days).
- For a person to judge: the Seal asks for 83% of everything that can be earned (78 of 94), and two of the things it leans on are easy to miss for a player: hatchet and rock-pick are sold in one shop only (item 14), and rope cannot be bought anywhere.
- Sure: the rows and the threshold yes (code read); the days are what ten bots in one world did, with plan code that improved during the run. Not measured: a fresh world on the final plan code (the long runs will give that).

### 19. Callings: no chapter was ever started before round 3 (harness gap, fixed), and none was finished in 30 days after

- What: the mentor page (`mentor.php`) offers a chapter with a button `do=start`. The bots' general form picker never presses a button named `start` (the name is on its deny list because of `adventure.php do=start`), so in rounds 1 and 2 and in most of round 3 every bot chose a calling and then never began its first chapter. Fixed in `gvb_plan_daily` (`lib/plan.php`): the mentor's forms are pressed directly (finish, hand in, start).
- Seen after the fix: run `seal120`, day 120: 8 of 10 bots started their chapter on the first day with the fix (`firsts.csv` `calling_start`). By day 150 none had finished one. Example of what a Journeyman chapter asks (Wayfinder, "The Trailmarker"): visit 6 regions, find 4 hidden places, gather 20 things, reach 3 steps off the road, walk 30 legs of road, walk one whole road end to end, fast travel twice, then bring a Hiking Staff and 2 Rope. The bots do not plan toward these tasks; they move with ordinary play.
- The same deny rule hid the village quests' "Take it on" button (`sidequest.php do=start`); fixed in `gvb_here` (`lib/acts.php`). First village quest taken on day 141 of `seal120`, first step on day 142.

### 20. A ruin's repair buttons are on the World page only

- What: at a ruined haven, wonder or delve the place's own page (`here.php`) shows "In ruins. Make it safe first on the World page." and has no button; "Take on the repair", "Hand in" and "Work here today" are only on `world.php`. Not a bug, but one more page a player must find. The mender stood at a ruin for nine days (days 131 to 140 of `seal120`) before the harness was taught to open the World page.

