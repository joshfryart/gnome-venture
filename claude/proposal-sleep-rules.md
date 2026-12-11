# Proposal: nap limit and late-bed rule

Status: PROPOSAL. Nothing built. Written 2026-12-11. Source: bot pilot (`tools/bots/FOUND_BUGS.md` items 5 and 6).

## 1. Today

- Sleep (`game_sleep`, `game/includes/game_clock.php`): game day +1, clock set to 06:00, energy full. Always 06:00, whatever the bedtime.
- Nap (`game_nap`): +40% of max energy for 2 game hours. No limit per day. No surcharge.
- Tired: from 22:00 every action costs +10% energy per hour started (22:00 = +10%, 05:00 = +80%). Never blocks.

## 2. What the pilot showed (30 bots, 30 game days)

- Naps: 4,318 naps against 800 sleeps. About 5 naps per bot per day. One day holds about 3 energy bars, not 1.
- Late bed: a gnome that stays up past 06:00 and then sleeps wakes at the 06:00 it already passed. 4 bot-days with sleep shorter than 0 minutes, 44 with under 2 hours. Full energy each time.

## 3. Proposed rules

### Naps
- **1 nap per game day** (new setting `nap_max_per_day`, default 1; 0 = no limit as today).
- A second nap is refused: "You are not sleepy enough for another nap today."
- No nap from 22:00 on: "Too late for a nap. Time for bed." (new setting `nap_until_minute`, default 1320).
- Camp naps on a trail follow the same count.

### Late bed
- **A night is at least 6 game hours** (new setting `sleep_min_hours`, default 6).
- Wake time = the later of 06:00 and bedtime + 6 hours.
  - Bed 22:30: wake 06:00 (as today).
  - Bed 00:00: wake 06:00 (as today).
  - Bed 02:00: wake 08:00.
  - Bed 05:00: wake 11:00.
  - Bed 07:00 (all-nighter): wake 13:00.
- Day counter still +1 per sleep. Energy still full. Bench sleep keeps its 30%.
- Work carried over from the day before still starts at wake time.
- The rest screen says the wake time before the player confirms.

## 4. What this changes for players

- A normal day (bed before midnight, at most 1 nap) is the same as today.
- A nap-heavy day loses energy: about 3 bars a day becomes about 1.4.
- An all-nighter costs the next morning instead of nothing.

## 5. Not in this proposal

- Tired surcharge numbers: unchanged.
- Inn, camp, bench prices: unchanged.
- No change to old worlds' data; rules apply from the next sleep or nap.

## 6. Questions

1. Nap limit: 1 per day, 2 per day, or shrinking naps (40%, 20%, 10%)?
2. Late bed: wake at bedtime + 6 hours (above), or keep 06:00 wake and give less energy for a short night?
