# Proposal: 1000-day bot run of the whole game

Status: PROPOSAL. Nothing built. Written 2026-12-11.

## 1. What exists today

- Fight bots only (`tests/pf_bots.php`, 7 bots) and single-system sims (garden balance, delves, catfish, pal jobs, rebuild, sights). No bot plays the whole game.
- So this needs a new harness. Size of that work: large.

## 2. How a bot plays

- In-process: a PHP runner loads the game and calls the same functions the pages call (`stop_do`, `spend_energy`, `game_sleep`, travel, garden, craft, fight). No browser, no HTTP. Reason: 300 bots × 1000 days is about 9 million actions; only in-process is fast enough.
- Each world is a fresh SQLite install in a temp folder holding 20 bots, so shared systems (stop adoption, founders, tournaments, town states) see more than one gnome.
- Every bot has a seed. Same seed = same run, so any bug found can be replayed.
- A bot acts by rules, not by AI: each game hour it lists what it may do, scores each by its role, and does the best one it can afford (energy, Petals, time left in its day).
- Fights are played by the existing fight bots (`pf_bots.php` policies).

## 3. Roles (10 kinds, all areas covered)

| Role | Share | Covers |
|---|---|---|
| Generalist | 10% | Everything on offer, spread evenly. Forced to touch every system at least once per 30 days when unlocked. |
| Gardener | 10% | Beds, soil, watering, seasons, breeding, hybrids, flowers, florist shifts, yard, pests. |
| Cook and crafter | 10% | Pantry, kitchen, drying, jars, crafting, alchemy, augments, tools. |
| Explorer | 10% | Roads, treks, Trail maps and Sights, stamps, closed roads, regions, Almanac unlocks. |
| Fighter | 10% | Road fights, decks, lairs, delves, health, gear. |
| Mender | 10% | Stop repair jobs, signature acts, landmark rebuilds, adoption tiers, perks. |
| Trader | 10% | Markets, prices, town jobs, shops, callings, Petal sinks. |
| Pal keeper | 10% | Puzzle Pals, Puzzles, Jigsaw, pal jobs, pal pantry, catfish. |
| Townsfolk | 10% | Villagers, friendship, errands, village quests, journey, town states, seals and standing. |
| Homebody | 10% | Never leaves the start region: what a casual stay-at-home player gets in 1000 days. |

## 4. Sleep profiles (3)

| Profile | Rule |
|---|---|
| Strict | Plans the day to be in bed by 22:30. Stops starting anything that would end later. |
| Lax | Keeps going after 22:00 while it has energy; in bed between 00:00 and 02:00. Pays the tired surcharge. |
| Uncaring | Each hour compares "keep going" against "sleep now" by expected gain; stays up, naps, or skips the night whenever that scores higher. |

Note: the day counter only goes up when a gnome sleeps. For the uncaring profile "1000 game days" is counted as 1000 × 24 game hours on the clock, and sleeps are reported separately.

## 5. How many bots

**Proposed: 300 bots.** 10 roles × 3 sleep profiles × 10 seeds. 30 generalists (10%). 15 worlds of 20.

- 10 seeds per cell gives a spread (best, worst, middle) for each role and profile, not one lucky run.
- 300,000 game days in total.
- Cost on this machine (4 cores): unknown until the pilot. My guess is 10 to 40 hours of running. If the pilot says more than 48 hours, I cut to 6 seeds per cell (180 bots, 18 generalists) and tell you.

## 6. What is recorded

Per bot, per game day (one row): level, XP, Petals in and out by source, energy used and wasted, minutes by activity, time in bed, tired surcharge paid, items gained and used, region and stop, fights won and lost, bars and jobs moved.

Per bot, once: the game day of each first (first sleep away from home, first region left, first stop mended, first lair, each level 5/10/20/30, each region reached).

Always: every refusal with its reason (what the bot wanted and could not do), every PHP warning or exception with seed and day, every day where nothing useful was affordable ("stuck days").

## 7. Stages

1. Build the harness and the 10 role rule sets. Check: each bot's actions are logged and replay the same from its seed.
2. Pilot: 30 bots (one per cell) × 30 days. Fix harness faults. Measure speed. Report to you with the real run time.
3. Full run: 300 bots × 1000 days, in the background, results saved every 100 days so a restart loses little.
4. Analysts: one agent per area reads its slice (economy, time and sleep, progression pace, each role's area, errors and stuck days).
5. Compiler agent: merges everything into one short artifact page for you: headline numbers, one table per area, the sleep-profile comparison, top 10 problems ranked, bug list with seeds. Raw data stays in the repo as CSV.

## 8. Limits (so the numbers are read right)

- Rule bots, not people. They show what the rules allow and where they jam; they do not show what is fun.
- In-process: page layout and button bugs are not found. A small extra: 10 bots play 30 days through the real pages over HTTP as a smoke check.
- Real-time features (things tied to the real calendar) are stepped by a fake clock; I list any that cannot be stepped.
- Art is not looked at.

## 9. Questions for Josh

1. Which code: `main` as it is live (3.0.00 + the almanac work), or wait and run it on the stop-jobs build so the new repair jobs are measured too?
2. 300 bots OK, or another number?
3. Uncaring profile counted as 1000 × 24 game hours (section 4): OK?
4. Roles in section 3: anything missing or not wanted?
