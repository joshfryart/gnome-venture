# Proposal: fewer, unique, involved stop acts + repair jobs

Status: PROPOSAL. Nothing built. Written 2026-12-11. Counts below come from a read of code and data files (two research passes), not from a live database.

## 1. What is there today

Stops: 148 villages, 14 market towns, 18 havens (3 newer havens are not stops), each one of 12 stop types.

Acts: 856 active rows, 15 kinds. A stop offers about 5 at once (3 fixed + 2 daily), up to about 17 with weather/time specials, answer acts, a story thread and adopter extras. Each act once per game day per stop.

| Kind | Rows | What the player does |
|---|---|---|
| check | 262 | Pick 1 of 1 to 3 approaches, dice roll. 3 rows have one sure option (one click). |
| craft | 107 | One click. Takes satchel items, gives an item. |
| tend | 88 | One click per game day, 3 to 5 days. |
| contest | 84 | Rock-paper-scissors, 3 buttons. |
| pick | 73 | Guess 1 of n shells. |
| lore | 67 | One click "Listen". |
| collect | 67 | Click a spot; the spot does not change the result. |
| rest | 46 | One click. |
| power | 45 | Guess a number with a hint. |
| buy, snack, swap, seedswap, gossip, thread | 21 | Shop tiles or one click. |

So 9 of 15 kinds are one click, and no act is tied to one place: acts are tied to a stop type (and partly a region).

Repairs today:
- Every stop has three bars per gnome: Repairs, Larder, Cheer. Any act adds points to one or two bars (table of 1,511 rows). Repairs fills from acts like "carry sacks".
- Villages only: the Repairs bar holds at 33 / 66 / 99 until a crate of items is handed in (0 energy, 0 game time, one button). Havens and market towns have no crate.
- Picture state per gnome: ruin (under 34), work (34+), fixed (100).
- Separate system: 21 landmarks (6 havens, 9 wonders, 6 delves) are "in ruins" and closed until a four-stage rebuild (items, coins, days of work).

## 2. Proposal

### 2.1 Each stop gets a fixed short menu

Per stop, per gnome, at most 4 things:

1. **Repair job** (until Repairs is mended). Unique to the stop. See 2.2.
2. **Signature act**. One act that only this stop has in its region. Always an involved kind: check with 2+ approaches, pick, power or contest. Drawn from the existing rows where one fits; written new where none does.
3. **Service** of the stop type: rest, stall, snack, seed swap, compost swap. Unchanged. Shown as a shelf, not as an act.
4. **Special** (0 or 1): one weather / season / time-of-day act, only when its condition holds.

No daily rotation, no core/extra pool. The menu comes from a new data file, one row per stop.

Cut from stops: lore, gossip, collect, tend, craft, the sure-thing checks, and every row not chosen as a signature or special. Rows stay in the data files (switched off for stops), so nothing is lost and market towns keep what they have.

Rough size after the cut: 166 stops × (1 signature + up to 1 special) = about 170 to 330 act rows in use, down from 856.

### 2.2 The repair job

Every village and haven has one named broken thing, written per place (example: Old mill in NA: "the cracked millwheel"; jetty in OC: "the storm-split planks"). The job has 3 stages. Each stage has two steps:

- **Bring**: hand over materials from the satchel. Uses the existing crate table (region tier 1 to 5, local finds, built parts, fine/rare finds, meals). Tier 1 stage 1 stays free, Wren's 4 free crates stay.
- **Work**: do the task. Costs game time and energy, and the gnome picks an approach (stat check). A good roll finishes more of the stage; a miss still counts, less.

| Region tier | Work sessions per stage | Game time per session | Energy per session |
|---|---|---|---|
| 1 (NA) | 1 | 60 min | 1 |
| 2 | 2 | 60 min | 1 |
| 3 | 2 | 90 min | 2 |
| 4 | 3 | 90 min | 2 |
| 5 | 3 | 120 min | 2 |

Numbers are a first guess, to be simulated before release. One work session per game day per stop.

The Repairs bar moves only from the job: stage 1 done = 34 (scaffolding picture), stage 2 = 67, stage 3 = 100 (fixed picture, perk for good). No more Repairs points from unrelated acts. Larder and Cheer keep filling from the signature act, the special and the services; points per act go up so the pace per visit stays about the same (to be simulated).

### 2.3 Havens

- 12 open havens: get a repair job like a village (they have none today).
- 6 ruined havens: the existing four-stage landmark rebuild is their repair job. Finishing it also mends the Repairs bar. No second job.
- Rest / Stay / Buy at a haven: unchanged.
- The 3 newer havens that are not stops, wonders, delves, lairs: not touched.

### 2.4 Not touched

Market towns, the hub, town acts, perks and their effects, the Larder/Cheer bars' meaning, stop adoption tiers, stamps, villagers and errands, story threads (see question 2).

### 2.5 Old worlds

- Bars keep their values. Mended stays mended, perks untouched.
- Job stage is read from the gate already paid (0 / 34 / 67 / 100). Banked points become finished work sessions.
- Old act rows stay in the table; the new menu decides what shows.

### 2.6 Screen (text sketch; real mockup comes with the build)

```
Old mill, Maplewold                     Being worked on
[picture]
REPAIR JOB  The cracked millwheel       Stage 2 of 3
  Bring:  Timber plank 2/2   Rope 1/2            [Hand over]  (greyed until all there)
  Work:   Fit the new spokes   90 min, 2 energy
          ( ) Heave it square  grit   fair 60%
          ( ) Measure twice    sense  easy 75%   [Start work]
DO HERE   Race the millrace (contest)            [Play]
FOR SALE  Bake stall   Seed swap   Compost swap
```

## 3. Work to do (the workflow)

1. Engine: menu file + loader, new pool, repair job (bring/work, stages, bar feed), haven link, old-world step, settings switch `stop_jobs_on`.
2. Screen: stop card, Here picture spots, dock strip, almanac/help text.
3. Writing, per region (14): the broken thing + 3 stage tasks for each stop; choose or write the signature act and special.
4. Tests: new suite for jobs; update the suites that assume the old pool (stops100, stopkinds, stop_marks*, repair_needs, dock_do_here, heredo, stop_extras, act_times, actfx and others).
5. Simulation of days-to-mend per tier, then a review pass.

Risk: large. About 30 test suites read the pool or the bars. Ships behind `stop_jobs_on` so it can be switched off.

## 4. Questions for Josh

1. Menu: fixed 4 slots as in 2.1, or keep a rotating list with the one-click kinds removed?
2. Cut acts: story threads, collect sets and tales: retire all from stops, or keep threads / collect as extras?
3. Repairs bar: job only, or job plus a small trickle from other acts?
4. Havens: as in 2.3, or leave havens for a later pass?
