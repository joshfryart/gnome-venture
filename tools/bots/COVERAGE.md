# Coverage: what the bots really touch

Status words:

- **COVERED**: a role does this on purpose, through the page's own POST handler, and the pilot shows it happening.
- **SHALLOW**: touched, but only by "open the page and press one of the buttons it shows" (no plan behind it), or only a small part of the system, or only a handful of times.
- **NOT COVERED**: no bot did it in the pilot. The reason is given.

"Pilot" = run `pilot`, 30 bots (one per role x sleep profile) x 30 game days = 900 bot-days. Counts are actions that went through / were refused by the game, summed over all bots, taken from `out/pilot/w*/coverage.csv`. A refusal is the game saying no (not enough energy, closed, not unlocked); refusals are data too (`refusals.csv`).

How a bot acts, in every row: a POST to the page named, with the fields of the page's own form, as the logged-in gnome. "Uses the page's forms" means the bot read the form from the page HTML first.

## The roles, plainly

| Role | What it really does | Depth |
|---|---|---|
| Generalist | All activities. Half its turns go to the activity it has not touched for longest (15 days or more), so every activity group is tried at least once in 30 days when it is possible where the bot stands. This is by activity group (the rows below), not by every single game feature. | Real for the covered rows, shallow elsewhere |
| Gardener | The bed loop at home (till, plant, water, harvest), sells crops, buys seeds, presses garden building / animal / yard buttons. No soil care, no breeding, no season plan, no florist shifts on purpose. | Bed loop real; the rest shallow |
| Cook and crafter | Makes a random recipe its stock allows at the kitchen and craft tables, collects pots, builds a Kitchen when offered. No recipe plan, no drying or jars (never unlocked). | Shallow |
| Explorer | Walks to places it has not seen, uses Sights, gathers, wanders off the road. Does not open closed roads on purpose. No treks. | Real for roads and Sights |
| Fighter | Walks and wanders for fights (policy "look"), spends stat points, presses deck buttons, enters lairs when at one. | Real for road fights; lairs and delves not |
| Mender | Repair job first at every stop, then acts, then walks to a stop not seen for 4 days. | Real for repair jobs and acts; rebuilds, adoption, perks not |
| Trader | Sells and buys at shops, town spots, takes jobs, market pages. It does not compare prices and it runs out of Petals. | Shallow as a trader |
| Pal keeper | Presses the buttons of the pal and mini-game pages. Cannot play the scripted games. Reached level 4 to 9 in 30 days. | Shallow |
| Townsfolk | Villagers (chat, gift, errand, deliver), stop acts, town spots, jobs, community pages. Does not follow quests. | Real for villagers; quests shallow |
| Homebody | Garden, stop acts and villagers; never takes a road out of its start region. | Real for what it does |

## Garden and home

| System | Status | Roles | How (page, action) | Actions seen in pilot |
|---|---|---|---|---|
| Garden beds: till, plant, water, harvest, weed, replant | COVERED | gardener, cook, homebody, generalist, others at home | `garden.php` `do=batch` (till / plant), `water_all`, `harvest_all`, `weed_all`, `replant_all` | till 670 ok; plant 1,079 ok, 785 refused; water 373 ok, 77 refused; harvest 394 ok, 26 refused; weed 0; replant 0 (weeding and replanting were never needed or offered) |
| Soil and fertility (compost) | NOT COVERED | - | The bot does not compost. When the game refuses a seed for poor soil it plants other seeds. The refusals are counted (see plant above). | 0 |
| Garden buildings, animals, helpers, signs, more beds, bigger yard | SHALLOW | gardener, cook, homebody, generalist | Uses the forms of `garden.php` (tabs bld, an, help, grow), `yard.php`, `residential.php`, `gnomebeds.php`, `rainbarrel.php`, `hollow.php`, `tend.php` | 254 ok, 271 refused |
| Breeding and hybrids | NOT COVERED | - | No bot crosses plants on purpose. Nothing under a breeding action was seen. | 0 |
| Seasons | SHALLOW | all | Seasons pass with the fake calendar (30 real days in the pilot, so about one month). Bots do not plan by season. `seasons.php` is only opened. | views only |
| Hovel: sleep, nap, furnish, tea, stat points, calling | COVERED (sleep, naps, stats) / SHALLOW (rest) | all | `hovel.php` `do=home_sleep`, `home_nap`, `inn_pay`, `inn_chores`, `bench`, `bench_nap`, `villager`, `camp_*`; `gnome.php` tabs stats, calling, furnish, today use the page's forms | sleep and naps 5,618 ok; own page 1,470 ok |
| Callings | SHALLOW | all (through the own page) | `gnome.php?tab=calling` forms. A bot picks whatever button is offered; calling quests are not followed. | 90 ok |

## Kitchen, crafting, alchemy

| System | Status | Roles | How | Actions seen in pilot |
|---|---|---|---|---|
| Kitchen (cooking) | SHALLOW | cook, generalist, others | `crafting.php?c=cooking` with `recipe_id`, `qty`; `collect_all`. Needs a Kitchen building first; the cook role builds one when the garden page offers it. Recipes are picked at random from what the stock allows. | make 159 ok, 24 refused; collect 91 ok, 141 refused |
| Pantry (drying, jars) | NOT COVERED | cook tried | `crafting.php?c=pantry`. Every try was refused: it needs a Pantry on a Kitchen, and no bot built one in 30 days. | 0 ok, 18 refused |
| Crafting (tools, garden, building, decor) | SHALLOW | cook, gardener, generalist, mender | `crafting.php?c=<table>` | 292 ok |
| Alchemy (potions) | SHALLOW | cook, generalist | `crafting.php?c=potions` | 73 ok |
| Workshop, tailor, tool mending, augments, wearing, crate | SHALLOW | cook, generalist | Uses the forms of `workshop.php`, `tailor.php`, `inventory.php` tabs, `kitchen.php`, `crate.php`, `customise.php` | workshop 58 ok, 10 refused; satchel (eat, mend, fit, use) 1,444 ok, 122 refused |

## Trade

| System | Status | Roles | How | Actions seen in pilot |
|---|---|---|---|---|
| Shops: sell crops, sell items, buy, special seed orders | COVERED | trader, gardener, cook, most others | `shop.php?id=N` `do=sell_crops`, `sell` with `qty[item]`, `buy` with `qty[stock]`, `sl_order`. The bot must stand in the shop's town. | 3,832 ok, 1,009 refused |
| Player market, market day, orders | SHALLOW | trader, generalist | Uses the forms of `market.php`, `marketday.php`, `town.php?view=orders` | 30 ok, 6 refused |
| Town jobs / tasks (daily, weekly, requests, journey tab) | SHALLOW | trader, townsfolk, generalist, others | `jobs.php` forms: take, deliver, claim. The bot takes jobs but does not work toward them; a job is done only if normal play happens to finish it. | 566 ok |
| Town square spots (library, tea house, notice board, benches, games on the green) | SHALLOW | trader, townsfolk, generalist | `town.php` (and `?spot=N`) forms | 1,707 ok, 156 refused |

## Roads and the world

| System | Status | Roles | How | Actions seen in pilot |
|---|---|---|---|---|
| Travel on roads (trail maps): start, walk on, sections, arrive, turn back, tolls, road problems, choices, meetings | COVERED | explorer, fighter, mender, trader, townsfolk, generalist; others now and then | `adventure.php` `do=start`, `trail_walkon`, `trail_next`, `trail_arrive`, `trail_toll`, `solve`, `choose`, `meet`, `trail_go`, `trail_back`. Route choice by shortest path over the world map toward a goal per role (new place, market, a stop not seen for 4 days, home). | 28,010 ok, 2,480 refused |
| Closed roads, Wardens' doors, dark tunnels, unknown ways | SHALLOW | same | The bot tries the road; the game refuses; the bot avoids that road for 5 days. It does not work to open them (no Seals plan, no lantern plan). | counted in the refused `road:start` above |
| Sights on the trail | COVERED | explorer, generalist, townsfolk (always); others one walk in four | `adventure.php` `do=sight` with the Sight's form, `trail_go` `gosg=<slug>` to walk to it | 4,854 ok, 82 refused |
| Gathering on the trail | COVERED | cook, generalist, explorer, gardener | `adventure.php` `do=gather` | 2,229 ok |
| Wandering off the road (explore) | COVERED | fighter, explorer, generalist | `adventure.php` `do=explore`, then the page's forms (visit, gather, deeper, return) | 12,612 ok, 53 refused |
| Fights (board fights) | COVERED | every bot that walks | Moves chosen by the fight bot policies of `tests/pf_bots.php` (one per role), sent as `adventure.php` `do=pfv_go`, `pfb_play`, `pfb_flip`, `pfb_pass`, `pf_finish` | 113,918 ok, 528 refused (moves; 9,037 fights ended: 6,649 won, 2,388 not won); intro screen 27 ok |
| Fight deck (puzzle box) | SHALLOW | fighter, generalist | Uses the forms of `puzzlebox.php` (random button) | 632 ok |
| Lairs, wonders, places at the end of a road | SHALLOW | fighter, explorer, mender, generalist | `here.php` forms at the place (enter, look, buy, stay, rest), then the lair's own forms. Lairs: entered 3 times in the pilot and left again each time; no lair was fought through. | place 131 ok, 12 refused; inside lairs 6 ok |
| Delves | NOT COVERED | - | Would be entered like a lair if a bot stood at one and the page offered the way in. None was entered in the pilot. | 0 |
| Treks | NOT COVERED | - | `trek.php` showed the bots no form in the pilot (nothing to press), so no trek was started. | 0 |
| Stamps, passport, regions | SHALLOW | all that travel | Not driven. Stamps and regions reached are recorded in `days.csv` and `firsts.csv` as they happen. | see firsts.csv |

## Stops and people

| System | Status | Roles | How | Actions seen in pilot |
|---|---|---|---|---|
| Stop acts (the things to do at a village, haven or market) | COVERED | mender, townsfolk, homebody, generalist, all others a little | `town.php` `do=local kind=<act>` with the fields of the act's form on `here.php` (option, item) | 5,608 ok, 770 refused (all acts together; per act in coverage.csv) |
| Stop repair jobs (`includes/stop_jobs.php`) | COVERED | mender first; generalist, townsfolk, homebody | `town.php` `do=local kind=_job_work` (work a shift) and `kind=_job_bring` (bring materials), from the job form on `here.php` | work 236 ok; bring 8 ok |
| Stop perks, adoption tiers, founders | NOT COVERED | - | Not driven and not checked. If a mended stop gives a perk the bots get it without noticing. Stops mended per bot are in `days.csv` (`stops_mended`). | 0 |
| Landmark rebuilds | NOT COVERED | - | `landmark.php` is opened when a bot stands at a place and `here.php` offers nothing; no rebuild form was met or used in the pilot. | 0 |
| Villagers of a stop: chat, gifts, errands, deliveries | COVERED | townsfolk; homebody, mender, generalist | `stopfolk.php` (the folk overlay's endpoint) `do=chat`, `gift`, `_errand`, `_deliver` | 1,474 ok, 137 refused |
| Friendship | SHALLOW | townsfolk | Rises as a side effect of chat and gifts. Not read or steered. | - |
| Hub villagers (`villagers.php`), `folk.php`, side quests, guests | SHALLOW | townsfolk, generalist | Uses the pages' forms | part of social: 162 ok, 61 refused |
| Village quests, journey | SHALLOW | townsfolk, generalist | `journey.php`, `jobs.php?t=journey`, `sidequest.php` are opened and any button pressed. No quest is followed step by step. | part of jobs and social |
| Community garden (shifts, beds, donations), contests entry | SHALLOW | townsfolk, generalist | `community.php`, `gotm.php` forms. A shift holds the gnome on a real-time timer; the bot ends the shift when it wants to walk. | 162 ok, 61 refused |

## Pals, games, books, events

| System | Status | Roles | How | Actions seen in pilot |
|---|---|---|---|---|
| Puzzle Pals, pal yard (adopt, buy, slots, naps) | SHALLOW | palkeeper, generalist | Uses the forms of `puzzlepals.php`, `palyard.php`, `catfish.php` | 123 ok, 22 refused |
| Puzzles, Jigsaw, Gifsaw, Catfish play | NOT COVERED | - | Played in the browser by script (`puzzles_api.php`, `puzzle_game_api.php`, `catfish_api.php`). The bots have no script engine and do not call these endpoints. | 0 |
| Pal jobs | NOT COVERED | - | Open at gnome level 10; `paljobs.php` sent the bots away in the pilot. | 0 |
| Mini-games (worms, memory, mushroom, pest, spit, race, marrow, letters, treehouse) | SHALLOW | palkeeper, homebody, generalist | Uses whatever plain forms the game pages show (start, hint, look, submit). Rounds that need the script are not played. | 453 ok, 54 refused |
| Tournaments | NOT COVERED | - | No bot entered one. No form for it was met. | 0 |
| Almanac / book, guide, daily, first week, passport page | SHALLOW (opened, almost nothing pressed) | explorer, generalist | Pages are opened (page count is in `days.csv`, `almanac_pages`); buttons pressed if any | 1 ok |
| Events, festival, fair, show, carve, gourmand | SHALLOW | gardener, generalist | Uses the pages' forms (enter a contest) | 75 ok, 33 refused |
| Wren's tour (new-player tour), theme, account, reports, feedback, mod tools, admin | NOT COVERED | - | Left alone on purpose (deny list). | 0 |

## Things the harness cannot see or step

- Anything that only happens in the browser: scripts, drag and drop, animations, the nav dock, pop-ups.
- Real-time features are stepped by the fake clock (one real day per game day, one real second per game minute inside a day). Timers shorter than a day (pots, jars, shop restock, cooldowns, community shifts) simply are done by the next game day; the bots never wait on one inside a day. Features with real-time windows longer than the run (monthly contests, seasons over months) see only the first 30 days of the calendar in the pilot and about 33 months in a 1000-day run.
- Nothing sends mail, push or web hooks; the mail log of each world copy is not read.
- Two gnomes never act in the same instant (bots take turns), so race conditions are not tested.
