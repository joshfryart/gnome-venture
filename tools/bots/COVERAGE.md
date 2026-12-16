# Coverage: what the bots really touch (round 3)

Status words:

- **COVERED**: a role does this on purpose with a plan (it reads what it holds and what the game offers, picks what it can afford or finish, and carries it through), by the game's own POST handler, and the pilot shows it happening.
- **PLAYED**: a real loop is played end to end, but without a plan behind the choice (the bot takes what the page or the endpoint offers), or with a fixed skill model instead of real play.
- **SHALLOW**: touched, but only "open the page and press one of the buttons it shows", or only a small part of the system, or a handful of times.
- **NOT COVERED**: no bot did it in the pilot. The exact reason is given.

"Pilot" = run `pilot`, 30 bots (one per role x sleep profile) x 30 game days = 900 bot-days, on the commit in `out/pilot/meta.json`. Counts are actions the game accepted / refused, summed over all bots, from `out/pilot/w*/coverage.csv`. A refusal is the game saying no (not enough energy, closed, not unlocked); refusals are data too (`refusals.csv`). What each bot touched per 30 days is in `out/pilot/w*/systems.csv`; what each bot holds every 10 days (marks, repairs, pals, hybrids, quests, Standing, Seals, buildings) is in `holdings.csv`.

How a bot acts, in every row: a POST to the page named, with the fields of the page's own form, as the logged-in gnome. Since round 2 many moves are sent "blind": the bot knows the state from the reply to its last request (the harness reads the gnome's row and trip after every request) and sends the next form without loading the page again. Where the page must be read (new place, unknown forms) it still is.

## Round 3: what is new, and when the bots get there

Round 3 added planned play (`lib/plan.php`, README "Planned play"). Two runs show it: the pilot `pilot` (30 bots x 30 days, final round 3 code) and the long test world `seal120` (10 bots x 150 days: explorer, mender, townsfolk, generalist, cook, each strict and lax; seed base 7000; the plan code improved during this run at days 40, 70, 90, 120, 130 and 140, so its days are an upper bound).

| System | Status | Roles | How | Seen (pilot, 30 days) | Seen (`seal120`, 150 days) |
|---|---|---|---|---|---|
| Expedition Standing and the Seals | COVERED | explorer, mender, townsfolk, generalist | The Seal plan: reads the Standing rows and works the open ones (lamps, Wren's stages, places, delve, lair, folk, garden) | PILOT_SEAL | Maizehollow Seal day 72 (mender, lax) and 101 (mender, strict); Mistmoor Seal day 131 (mender, strict). 2 of 10 bots hold a Seal, 1 holds both. Best others at day 149: 75.0, 71.8, 69.8 of 78 needed |
| Warden's doors, tier 3 areas | COVERED for the mender, else PLAYED | mender; any bot with both Seals | With both Seals the road through the door is taken like any other | 0 | first tier 3 area day 131 (Brinewick) |
| Stop adoption, tiers, hand back | COVERED | explorer, mender, townsfolk, generalist | `town.php` `do=local kind=_adopt`, `_give need=KEY qty=N`, `_release` | PILOT_ADOPT | adopt 7, give 46, hand back 4; lamps lit day 30, 40, 74, 107; a tier 2 stop day 102 |
| Wren's journey chapters | COVERED | explorer, mender, townsfolk, generalist (cooks through the Jobs page) | `journey.php` `do=step` (deliver, escort, defeat, help) where a step has a button; `do=hand_in ch=ID` when the satchel holds the stage's things; the plan gathers, crafts and cooks for the open stage | PILOT_JOURNEY | 52 stages handed in, 67 steps; chapters finished by day 149: mender (strict) 5, mender (lax) 2, four bots 1, four bots 0. 111 hand-ins crashed (FOUND_BUGS 17) |
| Callings: mentor chapters | PLAYED | all with a calling | `mentor.php` `do=start`, `hand_in`, `finish` once a bot-day. The tasks of a chapter are not planned; they move with ordinary play | PILOT_CALLING | chapter started by 8 of 10 bots on day 120 (the first day with the fix), none finished by day 150 |
| Village quests (the long errand of an off-road village) | PLAYED | every bot that stands at such a village | `sidequest.php` `do=start`, `step`, `finish` from the card on the village's page; harvest, fight and act steps move with ordinary play | PILOT_VQ | 2 taken on (day 141, the first day with the fix), 1 step |
| Tools from the hub shop | COVERED | all plan roles, cook, gardener, homebody | `shop.php?id=15` `do=buy` (hatchet, rock-pick), from anywhere | PILOT_HUB | 16 bought; first day 12 |
| Pantry | COVERED | cook, gardener, homebody, generalist | hatchet -> logs next to home -> Timber Planks at the building table -> `garden.php` `do=pantry_buy` | PILOT_PANTRY | Pantry added day 18 and 25 (cooks), 29 and 90 (generalists) |
| Delves and lairs for Standing | COVERED | plan roles | Walks to the area's delve and lair; inside them every role fights with the careful "look" policy | PILOT_DELVE | first delve cleared day 40; lair boss beaten by 6 bots, days 40 to 125 |
| Landmark repairs | COVERED up to the first stages | mender | After both Seals: `world.php` at a found ruin, `landmark.php` `do=repair_start`, `repair_hand`, `repair_work` | 0 (no Seals in 30 days) | 2 repairs taken on (day 140), 1 stage handed in (day 141), 3 clearing days (from day 146); none finished by day 150 |

## The roles: did each reach its own area by day 30? (round 2 pilot)

The numbers of this table and of the tables below it are from the round 2 pilot (they were not all counted again); the round 3 pilot's headline numbers are in the README.

Every role first follows a levelling path (garden, stop acts, jobs, wandering, roads) until its gate level (`GVB_GATES` in `lib/roles.php`), then its own weights.

| Role | Gate level | Level at the end (strict / lax / uncaring) | Day the gate was reached | Its own area in the pilot (sum of the 3 bots) | Reached its area? |
|---|---|---|---|---|---|
| generalist | 10 | 13 / 14 / 12 | 19 / 17 / 22 | systems touched in 30 days: 35 / 35 / 35 | Yes. Each of the three touched 35 of the 36 action groups any bot touched (never: compost; it does not build a compost bin). |
| gardener | 10 | 10 / 11 / 12 | 23 / 22 / 22 | garden 536, soil 117, compost 50, build 17; hybrids 0 / 0 / 0; buildings 5 / 5 / 7 | Mostly. Beds, soil, compost and buildings from the first days. Level 10 (breeding) only on day 22 to 23, so 7 days of breeding and no hybrid yet. |
| cook | 5 | 12 / 13 / 10 | 8 / 7 / 18 | cook 370, craft 129, alchemy 74, pantry 44 | Mostly. Kitchen, cooking, crafting, alchemy yes. Pantry no (no Timber Planks, see the Pantry row). |
| explorer | 8 | 13 / 16 / 14 | 15 / 10 / 14 | road 3,583, sight 712, explore 1,284, place 21, delve 35; places found 4 / 4 / 4 | Partly. Roads, Sights, wandering, delves in the three open areas (tier 1 and 2). Everything beyond is behind the Warden's doors. |
| fighter | 8 | 38 / 46 / 34 | 3 / 3 / 4 | fight 51,032, lair 85, delve 414, deck 685; fights won 4,251, lost 28 | Yes. Lairs entered 15 times by all bots together, the fighters beat the lair boss 3 times; delves played. |
| mender | 5 | 15 / 20 / 17 | 5 / 3 / 3 | stopjob 52, stop 1,929, place 18; stops mended 3 / 3 / 2 | Partly. Stop repair jobs: 8 stops mended. Landmark repairs: none, every ruin is behind the Warden's doors. |
| trader | 5 | 12 / 11 / 11 | 8 / 10 / 10 | shop 718, jobs 129, market 21, town 692 | Yes, as far as the game has a trade: sells on good days, buys, jobs, market pages. |
| palkeeper | 10 | 15 / 16 / 11 | 14 / 14 / 24 | jigsaw 1,971, catfish 1,527, pals 155, paljobs 612; pals held 3 / 3 / 0; pal jobs done:12 / done:24 / 0 | Yes for two of three. Level 10 on day 14, 14 and 24; pals found and pal jobs done by the first two. The third reached level 10 on day 24 and holds no pal yet. |
| townsfolk | 5 | 13 / 16 / 14 | 6 / 6 / 9 | folk 697, town 640, social 153, stop 859 | Yes. Villagers, errands, town spots, community pages. |
| homebody | 5 | 13 / 14 / 10 | 6 / 5 / 13 | garden 694, stop 844, folk 335 | Yes. Garden, stop acts, villagers, jigsaw and catfish at home; never leaves its start area. |

Fights are the main source of XP for every role (1.59 million of 1.76 million XP in the pilot), which is how the levelling path reaches the gates. The fighters end at level 34 to 46; all other bots at level 10 to 20 (see `FOUND_BUGS.md` item 10).

## Garden and home

| System | Status | Roles | How (page, action) | Actions seen in pilot |
|---|---|---|---|---|
| Garden beds: till, plant, water, harvest | COVERED | gardener, cook, homebody, palkeeper, generalist, others at home | `garden.php` `do=batch` (till / plant), `water_all`, `harvest_all` | till 735 ok; plant 1,457 ok, 50 refused; water 347 ok, 160 refused; harvest 383 ok, 35 refused; weed 0; replant 0 |
| Soil care: soil food and mulch | COVERED | gardener, cook, homebody, palkeeper, generalist | `garden.php` `do=batch act=soil` / `act=mulch` with `sq[]` and `item_id`. The bot reads which squares the game says can take a feed or a mulch and which soil items it holds (read only), then feeds those squares. | feed 640 ok, 40 refused; mulch 97 ok, 15 refused |
| Compost bin / worm farm | COVERED | gardener, cook, homebody | Builds the Compost Bin and Worm Farm when garden level and Petals allow (see buildings), then `garden.php` `do=add_scraps` when it holds scraps and `do=collect_all` | add 72 ok; collect 98 ok, 8 refused |
| Garden buildings | COVERED | gardener, cook, homebody, palkeeper, generalist | `garden.php` `do=build building=KEY`, by a build order per role (`GVB_BUILD_PLAN`), as soon as the garden level and the Petals allow (both read from the game) | 69 ok (per building in coverage.csv) |
| Animals, helpers, signs, more beds, bigger yard, critters | SHALLOW | same | Uses the forms of `garden.php` (tabs), `yard.php`, `residential.php`, `hollow.php`, `tend.php` | 314 ok, 224 refused |
| Breeding and hybrids | PLAYED (set up on purpose; outcome by the game's chance) | gardener, generalist | A hybrid needs two specific parent plants, both mastered, growing next to each other, gnome level 10, then 6% per full harvest. The bot reads which parent pairs it holds seeds for, buys missing parent seeds when a shop has them, and plants a pair in a checkerboard so they are neighbours. It does not steer mastery. Hybrids held are in `holdings.csv` (`hybrids`). | 1 hybrid seed found in the pilot (a homebody, recorded at day 29; `firsts.csv` `hybrid_seed_found`), 0 by the gardeners, who reached level 10 only on day 22 to 23 |
| Seasons | SHALLOW | all | Seasons pass with the fake calendar (30 real days in the pilot). Bots do not plan by season. | views only |
| Hovel: sleep, nap | COVERED | all | `hovel.php` `do=home_sleep`, `home_nap`, `inn_pay`, `inn_chores`, `bench_nap`, `camp_*`. The three sleep profiles read what each nap and sleep gave from the game's reply and plan with that (no rule is assumed); a refused nap is not tried again that game day. `days.csv` has every nap and sleep with bed and wake minute and energy gained (`rest_log`). | 4,251 ok, 3 refused |
| Hovel: furnish, tea, stat points, trophies | PLAYED | all | `gnome.php` tabs stats, furnish, today: the page's forms | 1,446 ok |
| Callings | PLAYED since round 3 (see the round 3 table) | all | `gnome.php?tab=calling`: picks a calling when offered; `mentor.php` start / hand in / finish once a bot-day. Chapters are in `holdings.csv` (`calling_chapters`). | 104 ok |

## Kitchen, crafting, alchemy

| System | Status | Roles | How | Actions seen in pilot |
|---|---|---|---|---|
| Kitchen (cooking) | COVERED | cook, gardener, generalist, others | Builds a Kitchen first (plan). Then `crafting.php?c=cooking` `recipe_id`, `qty`: the bot asks the game which recipes its stock and energy allow right now (the game's own `craft_fit`, read only), makes one, and collects pots with `collect_all` | make 220 ok, 121 refused; collect 115 ok, 165 refused |
| Pantry (drying, jars) | COVERED since round 3 (see the round 3 table) | cook, gardener, homebody, generalist | A Pantry needs a Kitchen, 600 Petals and 4 Timber Planks. Round 2: no bot got there, because the only shelf with a hatchet is at the hub (FOUND_BUGS 14). Round 3: hatchet from the hub shop, logs next to home, planks, `garden.php` `do=pantry_buy`, then jars (`pantry:make`, `jar_collect_all`). | round 2: add a Pantry 0 ok, 58 refused |
| Crafting (tools, garden, building, decor) | COVERED | cook, gardener, generalist, mender | `crafting.php?c=<table>`: what the stock allows, wanted items (planks) first | 390 ok |
| Alchemy (potions) | COVERED | cook, generalist | `crafting.php?c=potions`, same way | 123 ok, 80 refused |
| Workshop, tailor, tool mending, augments, wearing | SHALLOW | cook, generalist | Uses the forms of `workshop.php`, `tailor.php`, `inventory.php` tabs | workshop 47 ok, 18 refused; satchel (eat, mend, fit, use) 1,019 ok, 127 refused |

## Trade

| System | Status | Roles | How | Actions seen in pilot |
|---|---|---|---|---|
| Shops: sell and buy | COVERED | trader, gardener, cook, most others | `shop.php?id=N` `do=sell` with `qty[item]`, `do=buy` with `qty[stock]`. The bot reads the shop's stock and today's prices with the game's own price functions (read only). It keeps a stock per kind of goods, buys seeds it lacks and parent seeds for breeding first. The trader remembers the average price share per kind of goods and holds its goods when today's price is below that average. The game caps the sell price so that buying and selling again never pays; so there is no arbitrage to find, and the trader is a "sell at a good day" trader. Since the trader-loss fix it buys nothing to resell (it used to buy one random affordable thing a visit, decor, shop soup, cut flowers, and sold them back at 25 to 60% of what they cost: -268 Petals a bot-day at shops in a 3-trader, 20-day run, +121 after): only seeds when its own are low, wanted things, and an open order's goods (below). | 2,023 ok, 164 refused |
| Player market, market day, orders | SHALLOW | trader, generalist | Uses the forms of `market.php`, `marketday.php`, `town.php?view=orders`. With bots only, there are few offers. The trader also reads the order boards it can reach (Mossbottom's, its own town's) on each shop visit (`gvb_eval_orders`): keeps back from the shop what an order asks for, delivers a filled order, and buys an order's goods (or the cut flowers a dried-flower order needs, then hangs them to dry) only when the order pays at least 1.4 times their shelf price. That overlap is rare: no crop or dish in the order pools is on a shelf, and 24 of 176 flowers are. | 22 ok, 3 refused | 3.0.04: the trader also reads far orders (kind `far`, goods only another area sells), remembers them, buys the goods when it stands at that area's shop, and delivers; it does not yet plan a trip to that area, so far orders are filled only when its walks pass by.
| Town jobs (daily, weekly, requests, journey tab) | COVERED | trader, townsfolk, generalist, all others | `jobs.php`: hands in and claims first; takes at most 2 jobs a day, of the kinds the role can finish (`GVB_JOB_KINDS`); the job taken leans the rest of the day toward what finishes it (gather, harvest, cook, craft, fight) | 967 ok |
| Town square spots (library, tea house, notice board, benches, games on the green) | PLAYED | trader, townsfolk, generalist | `town.php` (and `?spot=N`) forms | 1,389 ok, 115 refused |

## Roads and the world

| System | Status | Roles | How | Actions seen in pilot |
|---|---|---|---|---|
| Travel on roads: start, walk on, sections, arrive, turn back, tolls, road problems, choices, meetings | COVERED | all that travel | `adventure.php` `do=start`, `trail_walkon`, `trail_next`, `trail_arrive`, `trail_toll`, `solve`, `choose`, `meet`, `trail_go`, `trail_back`. Route by shortest path over the world map toward a goal per role. | 42,362 ok, 282 refused |
| Warden's doors (Seals), closed roads | COVERED since round 3 (see the round 3 table) | explorer, mender, townsfolk, generalist | Round 2: no bot worked toward Standing; best Standing 32.2 by day 30, no Seal by day 60. Round 3: the Seal plan. A refused door is still avoided for 5 days. | refused starts are in `road:start` |
| Sights on the trail | COVERED | explorer, generalist, townsfolk (always); others one walk in three | `adventure.php` `do=sight`, `trail_go` `gosg=<slug>` | 3,460 ok, 8 refused |
| Gathering | COVERED | cook, generalist, explorer, gardener | `adventure.php` `do=gather tool=<tool>` with a tool the gnome carries (axe first when it is after planks) | 2,399 ok |
| Wandering off the road | COVERED | fighter, explorer, mender, generalist, all while levelling | `adventure.php` `do=explore`, `deeper` to a depth per role, `gather`, `visit` (a place the wander found), `return`. A gnome beaten three times in a day stops wandering for that day. | 19,107 ok, 12 refused |
| Fights (board fights) | COVERED | every bot that walks | Moves chosen by the fight bot policies of `tests/pf_bots.php` (one per role), sent as `adventure.php` `do=pfv_go`, `pfb_play`, `pfb_flip`, `pfb_pass`, `pf_finish` | 196,590 ok, 825 refused; intro screen 30 ok |
| Fight deck (puzzle box) | SHALLOW | fighter, generalist | Uses the forms of `puzzlebox.php` | 898 ok |
| Places off the road: wonders, havens, stays | PLAYED | explorer, fighter, mender, generalist | A place must first be found by wandering (wonders from depth 3, lairs from depth 5); then `landmark.php` `do=wonder`, `rest`, `stay`, `buy` from the form on `here.php` | 165 ok |
| Lairs | COVERED | fighter, explorer, generalist | `landmark.php` `do=lair`, then the lair's map (`adventure.php` `do=go`) square by square to the boss, and the boss fight. Not entered when the gnome is below half health. | entered 15 ok; moves inside 127 ok; lair boss beaten 3 times (the three fighters, days 4, 7 and 11) |
| Delves | COVERED | explorer, fighter, generalist | `landmark.php` `do=delve` (once per game day per place), route choice, the map square by square (unvisited squares first), fights, problems, the chest | entered 22 ok; inside 765 ok |
| Treks | NOT COVERED | - | Closed in a default install: the setting `trek_open` is 0 and `trek.php` answers "Treks are not open yet. Soon!". Only an admin can open them. | 0 |
| Stamps, passport, regions | SHALLOW | all that travel | Not driven. Stamps and regions reached are in `days.csv` and `firsts.csv`. | see firsts.csv |

## Stops and people

| System | Status | Roles | How | Actions seen in pilot |
|---|---|---|---|---|
| Stop acts (the things to do at a village, haven or market) | COVERED | mender, townsfolk, homebody, generalist, all others a little | `town.php` `do=local kind=<act>` with the fields of the act's form on `here.php` | 7,471 ok, 818 refused (per act in coverage.csv) |
| Stop repair jobs | COVERED | mender first; generalist, townsfolk, homebody | `town.php` `do=local kind=_job_work` and `kind=_job_bring` | work 249 ok, 6 refused; bring 7 ok |
| Stop jobs v2 (3.0.05): Do here is three jobs (Repairs, Larder, Cheer), a nap and a bed at an inn stop | TO MEASURE in the next run (code: `lib/acts.php` `gvb_a_stop`, `gvb_here`, `gvb_gather`) | mender first; generalist, townsfolk, homebody | `town.php` `do=local` with `kind=_job_bring` / `_job_work` / `_job_search` / `_job_deliver` and the form field `job=repairs|larder|cheer`. Gather: while a card says "Still missing: ..." (`mem job_missing`, first `job_goods_missing` in `firsts.csv`) the wander gathers forage. Bring: only when the Satchel holds the goods (the button is on). Work: one a day per job. Find: the Cheer card's search (`_job_search`). Deliver: `_job_deliver` when the bot stands at the named neighbouring stop (the bot does not steer toward it; `first_cheer_delivered` in `firsts.csv` says if it happened). The nap is `_rest` (`srest`); a bed at the inn (`_inn`) is left to the bot's own sleep rules. Action keys: `stopjob:bring:larder`, `stopjob:work:cheer`, `stopjob:search`, `stopjob:deliver`. Not yet run: no counts. | - |
| Lasting marks (they replaced the old stop perks), adoption tiers, founders | PLAYED (observed and recorded; not steered) | all | The old perks are retired in this version of the game; a gnome now earns lasting marks at stops (`stop_marks`) and uses them (`stop_mark_use`). `holdings.csv` records per bot every 10 days: marks held, mark uses, adopted stops, founder plaques, stops mended. In the pilot all 30 bots hold marks (4 to 16 each), 16 bots used one; no bot adopted a stop or became a founder; 28 bots mended at least one stop. | - |
| Landmark repairs (ruined havens, wonders, delves; `includes/rebuild.php` through `landmark.php` `do=repair_*`) | COVERED up to the first stages since round 3 (see the round 3 table) | mender | Every ruin lies in an area of tier 3 or above, behind a Warden's door that needs both tier 2 Seals. The repair buttons are on `world.php` only (FOUND_BUGS 20). | round 2: 0 |
| Area rebuild bar (`includes/area_rebuild.php`) | SHALLOW | - | A passive bar paid by repairs and crate hand-ins; not driven. | - |
| Villagers of a stop: chat, gifts, errands, deliveries | COVERED | townsfolk; homebody, mender, generalist | `stopfolk.php` `do=chat`, `gift`, `_errand`, `_deliver` | 1,397 ok, 141 refused |
| Village quests, journey | COVERED (journey) and PLAYED (village quests) since round 3 (see the round 3 table) | townsfolk, generalist, explorer, mender | Round 2: errands only. Counts per bot in `holdings.csv` (`village_quests`, `journey`). | part of folk and jobs |
| Community garden, contests, hub villagers, side quests | SHALLOW | townsfolk, generalist | Uses the pages' forms. A shift holds the gnome; the bot ends the shift when it wants to walk. | 153 ok, 55 refused |

## Pals, games, books, events

| System | Status | Roles | How | Actions seen in pilot |
|---|---|---|---|---|
| Jigsaw (free play) | PLAYED with a fixed skill model | palkeeper, homebody, generalist | The endpoint the page's script calls: `puzzles_api.php` `do=pstart pic=<slug> tier=easy|advanced|expert`, then `do=pfinish token drops`. Model: the bot always solves; it takes 5 to 10 real seconds a piece (the game refuses under 0.4 s a piece) with up to a fifth more drops than pieces; 1 go in 10 is left unfinished; tiers 45% easy (24 pieces), 40% advanced (96), 15% expert (216). The time passes on the bot's fake real clock (at most 3 hours a day), not on the game clock. | start 1,701 ok; finish 1,479 ok |
| Puzzle Pals: release, find on the map, adopt, slots | PLAYED | palkeeper, generalist | An advanced jigsaw releases pals; a released pal waits at a place on the map. The pal keeper walks to such a place and picks the pal up with `world.php` `do=ppal_collect`. `puzzlepals.php` / `palyard.php` forms for the rest. | pick up a pal on the map 52 ok, 15 refused; all pal page actions together 151 ok, 88 refused |
| Pal jobs | PLAYED | palkeeper, homebody | Open at gnome level 10 (`pj_min_level`) and need a pal. `paljobs.php` forms (`send_garden`, `send_trip`, `send_delve`, `send_station`, `send_shop` (3.0.06 shop shifts: tried first on every visit; the form only lists towns the bot has started mending), `collect`). | 158 ok, 593 refused |
| Catfish | PLAYED with a fixed model | palkeeper, homebody, generalist | The endpoint the page's script calls: `catfish_api.php` `do=tick play=N seq=K`, 2 batches of 20 taps a visit, 30 real seconds each. No skill is involved in the endpoint; the game caps ticks per 10 minutes. | 2,767 ok |
| GIFsaw | NOT COVERED | - | The endpoint has only tournament runs (`start` / `finish`), and tournaments are off in a default install (`puzzles_tournaments` = 0). | 0 |
| Tournaments (puzzle and jigsaw) | NOT COVERED | - | Off in a default install: settings `puzzles_tournaments` = 0 and `jigsaw_tournaments` = 0; only an admin can open them. | 0 |
| Other pal games in the page script (puzzle game rounds: `puzzle_game_api.php`) | NOT COVERED | - | Not driven. The endpoint checks a solved board that the page script builds; a solver was not written. | 0 |
| Mini-games (worms, memory, mushroom, pest, spit, race, marrow, letters, treehouse) | SHALLOW | palkeeper, homebody, generalist | Uses whatever plain forms the game pages show (start, hint, look, submit). Rounds that run in the page script are not played. | 311 ok, 32 refused |
| Rain Barrel game, Gnome Beds game, Gourmand, guests | NOT COVERED | - | Closed in a default install (settings `pz_barrel_open`, `pz_beds_open`, `gourmand_open`, `guest_open` are 0). | 0 |
| Almanac / book, guide, daily, first week, passport page | SHALLOW | explorer, generalist | Pages are opened; pages collected are in `days.csv` (`almanac_pages`), milestones in `holdings.csv` | 0 |
| Events, festival, fair, show, carve, market day | SHALLOW | gardener, generalist | Uses the pages' forms (enter a contest, vote, buy) | 70 ok, 31 refused |
| Wren's tour (new-player tour), theme, account, reports, feedback, mod tools, admin | NOT COVERED | - | Left alone on purpose (deny list). | 0 |

## Things the harness cannot see or step

- Anything that only happens in the browser: scripts, drag and drop, animations, the nav dock, pop-ups. Where a script only calls an endpoint (jigsaw, catfish), the bot calls the endpoint with a stated model instead.
- Features an admin must switch on (treks, tournaments, GIFsaw, Rain Barrel, Gnome Beds, Gourmand, guests) are not played: the run uses a default install and no bot is an admin.
- Real-time features are stepped by the fake clock (one real day per game day, one real second per game minute inside a day, plus the time a jigsaw or catfish visit takes). Timers shorter than a day are done by the next game day; the bots never wait on one inside a day.
- Nothing sends mail, push or web hooks.
- Two gnomes never act in the same instant (bots take turns), so race conditions are not tested.
