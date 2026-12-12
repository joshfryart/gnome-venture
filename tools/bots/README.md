# Bot harness (tools/bots)

Rule bots that play the whole game for many game days. Plan: `claude/proposal-bot-run.md`. What each role really touches: `COVERAGE.md`. Game bugs the bots found: `FOUND_BUGS.md`.

## How it works

- A run never touches the repo's `game/`. At the start it takes the committed tree of the current branch (`git archive HEAD game`, so files somebody is editing at that moment are not run; `--source worktree` copies the working tree instead) into a scratch folder (the template), installs a fresh SQLite database there, and copies the template once per world. `meta.json` records the git commit, the source and, for a working-tree copy, the uncommitted game files.
- A bot is a logged-in session. It registers and goes through `welcome.php` like a player, then plays by sending the same GET and POST requests a browser sends (same pages, same form fields, CSRF token, session). Every request runs the real page file in a forked child process, so every game rule in the pages applies. The harness never writes to the database. To decide what to do it also reads: after every request the child reports the gnome's own row and trip (read only), and some activities ask a read-only helper (`lib/observe.php`: the garden's squares, what the stock allows at the craft tables, a shop's stock and today's prices by the game's own price functions, what the gnome holds).
- Blind moves (round 2, speed): where the state after the last request tells the bot which form the page would show (walk on, next stretch, arrive, a road problem's answers, a nap, a fight move), it sends that form without loading the page first. If the game answers with a refusal the bot loads the page and goes on from what it shows. Scripted pages are played through the endpoints their script calls (jigsaw, catfish), with a stated model; see `COVERAGE.md`.
- Game time moves only when the game moves it (actions that cost minutes, naps, sleep).
- This is a change from the proposal, which said "call the game functions in-process, no pages". Much of the game's logic sits in the page files, so the bots go through the pages instead. Cost: it is slower (see Speed).

### What is changed in the copy (and only in the copy)

`lib/prep.php` rewrites calls in the copied PHP source so a run is repeatable:

- `random_int`, `random_bytes` -> seeded stand-ins (seed = bot seed + request number). SQLite `RANDOM()` -> a seeded function.
- `time`, `microtime`, `date`, `gmdate`, `idate`, `strtotime` -> a fake clock.
- `header`, `http_response_code` -> recorded, so the harness sees redirects.
- SQLite: WAL journal with `synchronous = OFF` (speed).
- `trail_authored_load()` (7 MB of trail map JSON decoded on every page) reads a PHP array file built once per world (speed; same data).
- Only with env `GVB_TRACE_PAY=1` at the start of a run: `q()` in the copy's `includes/db.php` also logs every `UPDATE users` that changes Petals or XP to `<world>/pay_trace.log` (request, page, `do`, the SQL and the chain of functions). This is how the sources of Petals and XP on page views were found (`FOUND_BUGS.md` item 8). Off by default.

Nothing else in the game is changed. Counts of each rewrite are in `meta.json`.

### The fake real clock

- Starts 2026-12-12 00:00 UTC. One real day passes per game day of a bot.
- Inside a day a bot's session starts at 12:00 UTC and one real second passes per game minute. So real-time energy trickle behaves like a 16 to 24 minute session per day, and real-time timers shorter than a day (cooking pots, drying, cooldowns, community shifts, shop restock) are done by the next game day.
- Bots in one world are on the same real day when they are on the same game day. A bot that is ahead on its own clock (uncaring profile) is also ahead on the fake real clock.
- Time spent in a jigsaw or at the catfish pond is real time, not game time: it moves the bot's fake real clock forward for the rest of that day (at most 3 hours a day).

## Commands

Run from the repo root. PHP 8.3 CLI with pcntl, posix, pdo_sqlite and opcache.

```
# pilot: 30 bots (one per role x sleep profile), 30 game days, 3 worlds of 10, one process per world
php tools/bots/run.php --run pilot --pilot --fresh

# the two long runs, side by side (see "The two long runs" below for the numbers behind the --jobs; start both, then raise run A when run B has ended)
# run A, wide: 300 bots, 15 worlds of 20, 150 game days
nohup php tools/bots/run.php --run wideA --worlds 15 --bots-per-world 20 --days 150 --checkpoint 10 --jobs 1 --seed-base 3000 > tools/bots/out/wideA.run.log 2>&1 &
# run B, deep: 30 bots, 3 worlds of 10, 1000 game days; each world holds all 10 roles for one sleep profile
nohup php tools/bots/run.php --run deepB --worlds 3 --bots-per-world 10 --days 1000 --checkpoint 10 --jobs 3 --seed-base 2000 --roles generalist,gardener,cook,explorer,fighter,mender,trader,palkeeper,townsfolk,homebody > tools/bots/out/deepB.run.log 2>&1 &

# progress per world (any time, from another shell)
php tools/bots/run.php status --run wideA
php tools/bots/run.php status --run deepB

# change how many worlds of a run play at the same time, while it runs (the file is read every 2 seconds; a higher number starts more worlds at once, a lower one takes effect as worlds end)
echo 4 > tools/bots/out/wideA/jobs

# resume after a kill, a reboot or a stop for disk space: the same command again (without --fresh). Each world goes back to its last checkpoint.

# proof of repeatability and of resume (3 small runs, compares every logged request)
php tools/bots/determinism.php --bots 6 --days 10

# sum the action counts of a run (for COVERAGE.md)
php tools/bots/coverage_counts.php pilot
```

Options of `run.php`: `--source head|worktree` (default head: the committed tree), `--jobs N` (processes, default 4), `--checkpoint N` (days between checkpoints, default 100; pilot 10), `--action-log` (every request of every bot to `actions-<bot>.log`; about 50 KB per bot-day, do not use on the full run), `--stop-after N` (stop at day N, for testing resume), `--scratch DIR` (where the world copies live; default the session scratch folder; env `GVB_SCRATCH` also works), `--seed-base N`, `--only w00,w03` (just these worlds), `--fresh` (delete the run first), `--roles a,b,c` (only these roles; the bot list is then one bot per role for strict, then for lax, then for uncaring, so a world of as many bots as roles holds every role once), `--min-free-mb N` (default 1500: the disk floor, see below).

Environment switches: `GVB_TRACE_PAY=1` (pay trace, above), `GVB_SLOW_EXIT=1` (let every request child shut PHP down the slow, normal way instead of ending at once after its report; for checking that the fast exit changes nothing), `GVB_FIGHT_VIEW=1` (load the fight page to get the board dealt, as round 1 did, instead of the cheaper stale-move request), `GVB_FIGHTS_PER_DAY=N` (a bot stops wandering off the road after N fights in a game day; off by default, a modelling choice that changes the data), `GVB_REQ_CAP=N` (requests a bot may send in one bot-day before the day is ended, default 5000; see "Runaway cap"), `GVB_LOOK_MAX=N` (the fight policy "look" plays out only its N best placements; default 0 = all, see `FOUND_BUGS.md` item 16), `GVB_CKPT_GZ=0` (keep the checkpoint database plain instead of gzipped). Test switches, never set in a real run: `GVB_TEST_TRAP=delve,lair,explore` (the bot stands still on such a trip, to force the escape path; `walkcreature`: on odd days it stands still in front of a creature on a walk), `GVB_TEST_GOAL=delve` (planning bots go straight for the area's delve and lair).

The worlds (game copies, databases, checkpoints) live in the scratch folder: about 420 MB once per run for the game's assets, about 60 MB for the template, about 70 MB per world at the start plus its database and one checkpoint (a world keeps only its latest checkpoint; the older one is deleted when a new one is complete, so there is nothing to prune). The results are in `tools/bots/out/<run>/`.

Disk floor: before a world starts, and at every checkpoint, the free space of the scratch disk is read. Under `--min-free-mb` (1500 MB) the world writes its checkpoint, sets its state to `stopped` with the reason `STOPPED FOR DISK SPACE ...` (shown by `status`), and ends; `run.php` starts no further world and exits with code 3 and a message. Nothing is deleted. Free some space and give the same command again: the run goes on from the checkpoints.

If the scratch folder is lost: the worlds, their databases and the checkpoints are gone, so the run cannot resume and the game databases cannot be looked at any more. What is kept: everything under `tools/bots/out/<run>/`. The CSV rows of a bot-day are written when that day ends (`days.csv`, `sleeps.csv`, `firsts.csv`, `stuck.csv`, `errors.csv`), the summed files (`coverage.csv`, `refusals.csv`, `timing.csv`, `systems.csv`, `holdings.csv`) at every checkpoint and at the end. So after a loss the results are complete up to each world's last checkpoint and `days.csv` up to the last finished bot-day.

## Bots

- 10 roles x 3 sleep profiles = 30 cells. Bot `i` gets cell `i mod 30` and seed `seed_base * (i div 30 + 1) + cell`. Worlds are consecutive slices of the bot list, so every world holds a mix. The list is in `meta.json`.
- Roles (`lib/roles.php`, `GVB_ROLES`): weights over activities. An activity is a small piece of play (`lib/acts.php`): work the garden, do an act or the repair job at the stop, walk a road, sell at a shop, and so on. Several activities are "open the page and use one of the things it offers" (the form buttons a player would see, minus a deny list of destructive or account buttons).
- Levelling path: below its gate level (`GVB_GATES`: pal keeper, gardener, generalist 10; fighter, explorer 8; the others 5) a role plays the levelling weights (`GVB_LEVELLING`: garden, stop acts, jobs, wandering, roads) plus a third of its own; from the gate on, its own weights.
- Sleep profiles (`gvb_sleep_call`): strict goes to bed from 21:30 and starts nothing that would end after 22:30; lax goes to bed at a random time between 00:00 and 02:00; uncaring compares each turn the energy per hour of carrying on, napping and sleeping, and may stay up all night.
- No sleep or nap rule is built in. The bot learns from the game's replies what the first, second, third nap of a game day gave (as a share of full energy) and what a sleep at a given hour gave, and plans with those numbers (`gvb_rest_learn`, `gvb_nap_guess`, `gvb_sleep_guess`). A nap the game refuses is not tried again that game day (counted in `nap_refusals`). So a change of the nap or late-bed rules needs no change here.
- A bot's day number is counted on its game clock: day `d` is 06:00 to 06:00, `floor((game_day * 1440 + game_minute - 360) / 1440)`. Sleeps and naps are reported separately.
- Fights are played with the fight bot policies of `tests/pf_bots.php` and `tests/pfboard_tune_v1.php` (copied at the start of a run), one policy per role (`GVB_FIGHT_BOT`). The moves are sent to `adventure.php` like the fight screen's script sends them. The board is dealt by the game on the first request that reaches a new fight; the bot sends a move with no fight number (what a stale page would send), the game answers "That page is from another fight" and stores the fresh board, and the bot plays from there. This costs a fifth of loading the fight page; it is not counted as a refusal.

## Planned play (round 3, `lib/plan.php`)

Explorer, Mender, Townsfolk and Generalist follow a plan toward Expedition Standing and the two Seals that open the Warden's doors (Maizehollow, area id 2, then Mistmoor, area id 5; both are needed for every tier 3 area). The plan starts at level 12 (`GVB_PLAN_LEVEL`) and takes a share of the bot's turns (`GVB_PLAN_ROLES`: explorer and mender 75%, townsfolk 65%, generalist 55%); the rest of the time the role plays as before. The bot reads its Standing rows, the stops, its stop's needs, the open stages of Wren's chapters, its satchel and tools from the game (read only, `gvb_eval_plan` in `lib/observe.php`) and then does the first thing on this list that applies:

1. A journey step with a button where it stands (`journey.php do=step`); a stage whose things are all in the satchel (`journey.php do=hand_in ch=ID`, from anywhere); Wren's chapter pages every 3 days (opening them starts the chapter rows).
2. Tools: a hatchet and a rock-pick from Twigg's shelf at the hub (`shop.php?id=15`, reachable from anywhere).
3. Its own stop: hand the stop back (`town.php do=local kind=_release`) once its lamp is lit (tier 1) while more lamps are wanted, else hand in what the next tier needs (`kind=_give need=KEY qty=N`).
4. Make Timber Planks, Dressed Stone and Rope at the building table from what it holds; cook a Meal when a stage asks for one (it builds a Kitchen at home first when the game says one is missing).
5. Adopt a road village that has no lamp when two lamps are not lit yet (`kind=_adopt`, 300 Petals); become a Regular at the road villages (3 visits with an act).
6. Gather what it is short of (logs with the axe, flint and red ochre with the pick, cottongrass by hand, the area's local material for its stop) where the land is right, else walk to the nearest known place with that land; also in the start area.
7. Walk to where something waits: its stop, a village to adopt, a village where it is not a Regular yet, the area's delve and lair (inside them every role fights with the careful "look" policy), the home garden once a week to grow the area's crops and flowers (the seeds are bought when a shop has them), the villages for errands and stop threads, the market town for a townsfolk friend.

After both Seals the mender goes on to the ruins (`gvb_plan_ruin`): it reads which havens, wonders and delves of the tier 3 areas are in ruins for it and which of those places it has found, keeps its own wandering inside one such area (that is how places are found), walks to a found ruin, takes the repair on and then presses the button that fits the open stage (`landmark.php` `do=repair_start`, `repair_hand`, `repair_work`; the buttons are on `world.php` only, the place's own page says "Make it safe first on the World page"). For a stage it makes planks, stone and rope, cuts pine logs, cooks meals. Other things a stage can ask for (crops of the area, a named feast, lanterns, wax) are not planned.

Any role with a calling opens `mentor.php` once a bot-day and presses finish, hand in or start when the page offers it (taken straight from the mentor's forms: the general form picker never presses a button named `start`). Village quest cards (`sidequest.php` forms on the page of an off-road village: take it on, the step's button, finish) are pressed on arrival; steps that count harvests, fights or stop acts move with ordinary play. Cook, gardener and homebody (the generalist one turn in three) follow the Pantry path once the game says planks are missing: hatchet from the hub shop, logs next to home, planks, `garden.php do=pantry_buy`.

Runaway cap: a bot that has sent more than 5,000 requests in one bot-day (`GVB_REQ_CAP`; the largest real day so far is about 2,100, the median 280) writes a `stuck.csv` row `runaway`, leaves any trip and goes to sleep. A trip that goes round in circles (40 turns with no change of state) is left by the first door that works (`return`, `leave`, `trail_back`, ...), with a `stuck.csv` row `left a trip that would not end`; the bot carries on. A bot stops (`BOT STOPPED`) only when it cannot sleep three times in a row.

## Output (tools/bots/out/<run>/)

- `meta.json`: commit, version, numbers, the bot list, the rewrites, wall time of each session.
- Per world `wNN/`:
  - `days.csv`: one row per bot per game day (level, XP, Petals, energy used / gained / lost to sleeping with energy left, sleeps, naps, bed minutes, bedtime, tired actions and surcharge estimate, Petals in and out by activity, XP by activity (`xp_by`), minutes by activity, items, fights, repair job turns, stops mended, stamps, Almanac pages). Petals and XP that arrive on a page view are booked under the source `view`. Rests: `nap_energy`, `sleep_energy` (energy gained from naps and from sleeps), `rest_log` (every rest of the day as `n|s@bedMinute>wakeMinute+energy`, minutes of the game day, n = nap, s = sleep), `nap_refusals`. The tired surcharge is an estimate (`tired_surcharge_est`: actions after 22:00 times the rule's 10% per hour), not read from the game.
  - `systems.csv`: per bot and 30 days, the list of systems it touched and the count of every action key (to check "the generalist touched everything unlocked").
  - `holdings.csv`: per bot every 10 days, read from the database (read only): lasting marks held and used, adopted stops, founder plaques, stops mended, landmark repairs and runs, hybrids, pals, pal jobs, journey, calling chapters, village quests, jigsaws done, garden buildings, recipes, Almanac milestones, Expedition Standing per area and Seals.
  - `firsts.csv`: the game day of each first (first sleep, first sleep away from home, first road, first fight won, first stop job, stop mended, region left, each region, places found, lair boss beaten, Pantry added, first pal found, levels 5/10/20/30/40/50, calling).
  - `refusals.csv`: every refusal, counted per bot, action, reason and 10-day block.
  - `errors.csv`: every PHP warning, notice, exception, crashed request and new line in the game's own error log, with bot, seed, day, action and POST fields. At most 50 rows per distinct error; `errors_summary.csv` has the full counts.
  - `stuck.csv`: days with no useful action, bots that could not rest, bots that stopped (`BOT STOPPED`), a trip that would not end and was left (`left a trip that would not end`, with the kind of trip and the door that worked), a day cut by the request cap (`runaway`).
  - `sleeps.csv` (round 3): one row per sleep: how (home bed, inn paid, inn for chores), bed minute and clock, energy before, full energy, the sentence the game showed and the "about N% of a full rest" in it, energy after, the least the floor rule allows (`floor_rule_min`), and `check` = `ok` or `LOW` (after < floor).
  - `coverage.csv`: count of every action key (ok / refused). `timing.csv`: wall time per request kind.
  - `progress.json`, `world.log`.

## Round 3: checks, speed, size and the two long runs (2026-12-12)

### What the round 3 runs showed

- Pilot (`out/pilot`, 30 bots x 30 days, final code): PILOT_HEALTH
- Long test world (`out/seal120`, 10 bots x 150 days: explorer, mender, townsfolk, generalist, cook, strict and lax; seed base 7000; resumed several times on newer plan code, the last time at day 140): 0 bots stopped, 1 `stuck.csv` row (below), errors: `fair.php` line 86 warning 248 times, the `on_road()` crash 111 times (FOUND_BUGS 1 and 17). Maizehollow Seal on day 72 and 101 (the two menders), Mistmoor Seal and so both Seals on day 131 (mender, strict), first tier 3 area the same day, first landmark repair taken on day 140, first stage handed in day 141, first clearing day 146. Journey: 52 stages handed in, chapters finished per bot 5, 2, 1, 1, 1, 1, 0, 0, 0, 0. Callings: a chapter started by 8 bots on day 120 (first day with the fix), none finished. Village quests: 2 taken on from day 141 (first day with the fix). Pantry: day 18 and 25 (cooks), 29 and 90 (generalists). Details and the Standing budget: FOUND_BUGS 18 to 20, COVERAGE round 3 table.
- Stuck trips and runaway days. (a) Forced: with the test switch `GVB_TEST_TRAP=delve` a bot inside a delve stops moving on purpose; on 4 bot-days the 40-turn rule fired and the bot left by the game's `leave` button, slept and went on. With `GVB_TEST_TRAP=explore`: 277 forced circles, all left by `return`. With `GVB_TEST_TRAP=walkcreature` (a creature in the way on a walk): 12 circles left by `leave` or `trail_back` after fighting the creature first; 0 bots stopped in all three. (b) Natural: `seal120`, bot 6 (mender), day 42, inside the delve Jaguar Root Caves: "left a trip that would not end", door `leave`; the bot played on to day 150. That is the day-45 situation of round 2, now with a way out. (c) Request cap: with `GVB_REQ_CAP=150` in a test run, 18 bot-days were cut with a `runaway` row and ended by sleeping; 0 bots stopped. In real runs the cap of 5,000 was never reached (largest bot-day about 2,100 requests).
- One bot did stop in an earlier round 3 pilot (world 1, bot 17, mender, seed 1017, day 23): a side path with a square "Blocked: dark passage: needs a lantern" and a creature in the way, so no door worked. Fixed (fight first, then the doors; the route is left alone for 5 days). PILOT_BOT17
- Sleep check (`sleeps.csv`, floor rule): pilot PILOT_SLEEPS. `seal120`: 1,500 sleeps, 1,499 `ok`, 1 `LOW` (energy 101 of 100 before, 100 after: FOUND_BUGS 15). Bed 18:00 to 22:00: 735 sleeps, 731 woke full, the 4 that did not were all "inn for chores" (the chores move the bedtime); 22:00 to 24:00: 10, all full; 00:00 to 03:00: 748 sleeps, 337 woke full (the others had been above the floor already or got the floor of a short night).
- Fight search (`GVB_LOOK_MAX`): measured, left off (FOUND_BUGS 16): 97.5% wins instead of 100%, 31% less time per bot-day, but a third fewer fights and XP for the fighters.
- Resume twice: 2 worlds x 3 bots x 6 days stopped at day 2 and at day 4 and resumed, against a straight run: all CSV files byte-identical for both worlds (a bug that lost a world's joins at the second resume was fixed in `world.php`).
- Disk floor: a test run started with the floor just under the free space stopped after day 1 with a checkpoint and the message `STOPPED FOR DISK SPACE ...`, exit code 3; the same command with the normal floor resumed it to the end (3 bots x 6 days, 18 rows in `days.csv`).
- Determinism on the final code: `php tools/bots/determinism.php --bots 6 --days 10`: two straight runs and one stopped at day 5 and resumed are byte-identical in 15 files each (every request log, days, sleeps, firsts, refusals, coverage, errors, stuck, systems, holdings), 9,264 logged requests. Six bots in ten days do not reach the Seal plan's later steps; the plan's repeatability rests on the same seeded choices, and on the resume test of `seal120` only as far as it ran on without a crash.

### Speed

- Pilot, final code, 3 worlds side by side with one more process: PILOT_SPEED
- A world gets slower as it ages, then levels. Plan roles and cooks (`seal120`, 10 bots): 5.9 s per bot-day in days 0 to 19, 9 to 11 s in days 19 to 45, 11.7 s in days 50 to 85, 10.1 s in days 90 to 120, 8.0 s in days 140 to 150. Fighter world (pilot world 1: 2 explorers, 3 fighters, 3 menders, 2 traders): about 20 to 22 s per bot-day over days 0 to 30, 27 to 30 s at days 24 to 30, 22 s at days 30 to 36. By role near day 30: fighter about 45 s, mender about 33 s, the others 5 to 9 s per bot-day. The fighters are level 56 at day 30. Nothing is measured for fighters beyond day 36 or for any world beyond day 150.
- Estimate for the long runs: 14 to 22 s of one process per bot-day for a mixed world of run A (days 0 to 150), 16 to 25 s for run B (days 0 to 1000; the upper end allows for growth nobody has measured).

### The two long runs

| | Run A "wideA" | Run B "deepB" |
|---|---|---|
| Size | 15 worlds x 20 bots x 150 days = 45,000 bot-days | 3 worlds x 10 bots x 1000 days = 30,000 bot-days |
| Bots | the 30 role x profile cells, 10 of each; every world holds a mix | `--roles` with all 10 roles: world 0 = the 10 roles strict, world 1 = lax, world 2 = uncaring (one bot per cell; a world's profile is the same for all its bots) |
| Process time | 175 to 275 hours of one process | 133 to 210 hours of one process; each world 44 to 70 hours |
| Scratch disk | 3.2 to 4.7 GB | 1.8 to 2.9 GB |
| Output under `tools/bots/out/` | about 52 MB | about 35 MB |

- Both together on 4 cores: 308 to 485 process-hours, so **77 to 121 hours of wall time (3.2 to 5 days)** if all 4 cores stay busy. Run B can use only 3 processes (3 worlds), so the shortest total is: B with `--jobs 3` and A with `--jobs 1` from the start; when B's worlds end (after 44 to 70 hours), raise A with `echo 4 > tools/bots/out/wideA/jobs`. The other way round (A with 3, B with 1) leaves B's three worlds to run one after the other at the end on one core each: 102 to 162 hours.
- Without `--roles`, run B's world 1 would hold all the fighters and menders and take 57 to 110 hours alone, and the worlds would not be comparable; hence `--roles`.
- Disk: database 33 to 36 KB per bot-day in a plan-role world (54.6 MB at day 150 with 10 bots; the game's `expeditions` table is three quarters of it), 63 KB in the fighter world, 20 to 24 KB in mild worlds; a checkpoint is the gzipped database (17% of it) plus the bots' state; a world's folder about 60 MB besides; 416 MB assets and 61 MB template once per run. Both runs: 5.0 to 7.6 GB of the 10.6 GB free today (after this round's clean-up), floor 1.5 GB. If run B's databases grow faster than a straight line after day 150, the disk floor stops the run cleanly; nothing is deleted, no game row is touched.
- Seeds: a bot's seed is seed base x (copy + 1) + cell number (cell = role x profile, 0 to 29). Run A uses seed base 3000 (seeds 3000 to 30029), run B 2000 (2000 to 2029); the pilot used 1000 to 1029 and `seal120` 7000 to 7009, so no seed is used twice.
- Results are written under `tools/bots/out/wideA/` and `tools/bots/out/deepB/` as the runs go (see "If the scratch folder is lost" above).

## Speed and size (round 2 pilot, 2026-12-11, 4 processes on 4 cores)

Measured: the pilot (3 worlds of 10 bots, 30 days) with the 60-day world as the fourth process.

- Pilot: 900 bot-days took 8,028 seconds of process time: **8.9 seconds of one process per bot-day**, 405 requests per bot-day, 22 ms per request. Wall time 85 minutes, set by the slowest world. Round 1 was 9.0 s per bot-day (357 requests, 25 ms). The target of 2.3 s per bot-day is missed by a factor of about 4.
- What was gained and where it went. A request with nothing to do fell from 10 ms to 5 ms (the child ends at once after its report instead of letting PHP tear down), the road page between road moves is no longer loaded (28% of round 1), the fight page is no longer loaded to deal a board, `here.php` is kept per place and day. In the first days of a run a bot-day now costs 2.3 to 2.9 s. But the bots now play much more per day: they wander, level and fight. By world: the garden / cook world 3.9 s per bot-day, the pal / townsfolk / homebody world 5.9 s, the explorer / fighter / mender world 17.0 s. By role: fighters send 929 requests per bot-day and menders 876, the others 184 to 344.
- Where the time goes now: fight moves 56% (`pfb_play` 131,881 requests at 23 ms, `pfb_flip`, `pfb_pass`, `pf_finish`, `pfv_go`); a fight move costs 10 ms in week one and 27 ms in the fighter world, because the fight policy from `tests/pf_bots.php` searches a bigger hand at higher levels (the fighter's policy "look" most of all). Then `adventure.php` page loads 7%, `here.php` 6%, `town.php` 4%.
- Growth with the age of a world (60-day world, 10 bots: generalists, gardeners, cooks, one explorer): 2.6 s per bot-day in days 0-10, 4.3 in days 10-20, 5.7 in days 20-30, then level: 6.3, 5.9, 5.4 in days 30-40, 40-50, 50-60 (the middle of that run shared the cores with 6 processes; an earlier 60-day run on 4 processes gave 5.1, 5.3, 5.0 for the same three blocks). Requests per bot-day rise from 160 to about 290 by day 20 and stay there; the time per request rises from 16 to about 19 ms. So a bot-day after day 30 costs about 1.35 times the average of days 0-30 in that world. The fighters were still getting slower at day 30 (level 34 to 46).
- Full run by these rates: 300 bots x 1000 days = 300,000 bot-days. At the pilot's 8.9 s: 186 hours on 4 processes (7.7 days). With the 1.35 for older worlds: about 250 hours (10.5 days). The largest run that fits 48 hours: about 77,000 bot-days at the pilot's rate (75 bots x 1000 days, or 300 bots x 255 days); about 57,000 with the factor (57 bots x 1000 days, or 300 bots x 190 days).
- Ways to get nearer, none of them measured: a cheaper fight policy for the fighter role; `GVB_FIGHTS_PER_DAY` (a cap on fights per game day; it changes the data); fewer fight-heavy bots; more cores (one process per world, so 8 cores halve the wall time).
- Not done: playing several fight moves in one request by calling the game's `pfight_do()` in a loop (it would copy what `adventure.php` does around that call and could drift from the page), and a persistent worker (see Known limits).
- Determinism on the final code: `php tools/bots/determinism.php --bots 6 --days 10`: two straight runs and one stopped at day 5 and resumed are byte-identical in 14 files each (every request log, days, firsts, refusals, coverage, errors, stuck, systems, holdings), 9,547 logged requests.
- Output: 952 KB for the pilot's 900 bot-days, about 1.1 KB per bot-day: about 320 MB for a full run as plain CSV. A finished world gzips `days.csv` and `refusals.csv` itself when they pass 4 MB.
- Scratch space: 416 MB once per run (assets) + 55 MB (template) + per world about 60 MB for the game copy, its database and one checkpoint (a copy of the database). The database grows in a straight line and most of it is the game's `expeditions` table (finished trips are kept; 14 to 15 MB of 22 MB): from 5 MB at the start to 13 to 23 MB at day 30 with 10 bots (0.3 to 0.6 MB per game day; the fighter world is the big one), 22 MB at day 60 in the mild world (0.3 MB per game day). If the line holds, a 20-bot world is 0.6 to 1.2 GB at day 1000, twice that with its checkpoint: **about 18 to 36 GB for 15 worlds**. The scratch disk has 12 GB free today, so the full run does not fit there; point `--scratch` (or `GVB_SCRATCH`) at a disk with 40 GB or more. Not measured beyond day 60. Checkpoints are not the problem (one per world, replaced each time); the game database itself is.

## Helper scripts (for working on the harness)

- `page.php WORLD/game BOT PAGE [k=v ...] [--html]`: one request as a bot; prints the forms the bot would see.
- `mkworld.php DIR N`: a world copy with N joined bots, no run.
- `trace.php DIR BOT [role] step...`: single steps (`get:PAGE`, `forms:PAGE`, `do:ACTIVITY`, `turn:N`, `rest`, `nap`, `road:N`, `goto:KIND`) with the request log on screen.

## Known limits

- Bots see forms that are in the page HTML, and call two script endpoints with a fixed model (jigsaw, catfish). Other things that only work through JavaScript (mini-game rounds, puzzle game rounds, drag and drop) are not played. Features an admin must switch on are not played. See `COVERAGE.md`.
- A persistent worker process per world (instead of a fork per request) was looked at and not done: the game's pages end with `exit`, keep static caches and define constants per request, so a request cannot be run twice in one process without changing the game. `opcache.preload` was tried: no gain, and it broke constants defined at run time.
- No page layout, CSS or script is checked.
- Round 2: one bot of the 60-day world stopped on day 45 (`out/long60/w00/stuck.csv`: "day would not end"): it walked round inside a delve, where moves cost no game time, and could not rest there. The way out is proven in round 3, see "Stuck trips and runaway days" in the round 3 section.
- Fewer page views than a browser: the bot does not load a page it does not need. Things the game does on a page view therefore happen less often than for a person (the random event roll of about 1 in 150 page views, settlements paid on a view). Two were found to matter and are now always loaded: the shop page (it restocks the shelves) and the place page after arriving (it stamps the visit). There may be others.
- One process per world; a world's bots take turns day by day (bot 0 plays its whole day, then bot 1, ...). They share the world's database (markets, stop repair progress, contests) but never act at the same instant.
