# Sleep rules: shrinking naps and the short night

Status: DECIDED by Josh on 2026-12-11 and BUILT the same day (branch `claude/stop-acts-179695680723189`, not merged). Section 3 below was the proposal and was NOT chosen; Josh picked the other option of each question in section 6. The rules as built are in section 0. Source: bot pilot (`tools/bots/FOUND_BUGS.md` items 5 and 6).

## 0. Rules as built

### Naps shrink (question 1: shrinking naps)
- No limit on the number of naps.
- Per gnome per game day: 1st nap = 40% of max energy (setting `nap_energy_pct`), 2nd = 20%, 3rd and every later nap = 10%.
- New setting `nap_shrink`, default `100,50,25`: percent of `nap_energy_pct` for nap 1, 2, 3 ...; the last value repeats. Empty or `100` = every nap gives the same (the old behaviour).
- Healing from a nap shrinks the same way. A nap still takes `nap_minutes` (120).
- One count for hovel naps, bench naps, camping gear naps and Trail camp spot naps.
- A sleep starts the count again. Stored in `users.nap_day` (the game day the count is for) and `users.nap_count`; another `game_day` means no nap yet today, so nothing has to be reset. Both are written in the same update as the clock (compare-and-set on `game_day` and `game_minute`), so a double submit counts once.

### A short night gives less (question 2: keep the 06:00 wake)
- A sleep wakes at 06:00 of the next game day, day counter +1, as before.
- Share of a full rest = game time from bedtime to that 06:00, out of 6 hours (new setting `sleep_full_hours`, default 6; 0 = every sleep is full, the old behaviour).

| Bedtime | Share |
|---|---|
| 22:30 | 100% |
| 00:00 | 100% |
| 01:00 | 83% |
| 03:00 | 50% |
| 05:00 | 16% |
| 06:00 or later | 0% |

- Energy after the sleep = share x max energy, and never lower than before the sleep.
- Bed at or after 06:00 is NOT refused. Josh's option text said "refused, nap only", but the day only moves on by sleeping, so a refusal would leave the gnome stuck. The sleep is allowed, moves to 06:00 of the next day and gives 0%.
- The share multiplies with the place: bench 30% x 03:00 = 15%.
- Healing follows the same share. An inn fee is paid in full, no refund. Inn chores take their 3 hours first, so they shorten the night. Work carried over still starts at wake time.

### What the player sees
- Before the tap: "Short night: you will wake at 06:00 with about 50% of a full rest." or "No night left: you will wake at 06:00 on the next day with no energy or health back." On the Hovel page, the slim Home, the bed card, the dock's Rest piece and the Trail camp card.
- Nap buttons show what the next nap gives ("+20% energy", "Nap +20%") and, from the 2nd nap, "Nap 2 today: each nap gives less until you sleep."
- After: "A short night in bed. A new day, with about 50% of a full rest." "Energy full" is only said after a full night.
- Guide page and Almanac pages 'Sleeping and the game day' and 'Resting away from home' explain both rules.

### Not changed
- Tired surcharge, prices, camping gear charges.
- A gnome that goes to bed after 06:00 still wakes at the 06:00 it already passed (the game tick goes back). The short night rule removes the reward for it, not the time jump.

### Tests
`tests/sleep_rules.sh` (in CI `DEFAULT_SUITES`).

## 1. Today

- Sleep (`game_sleep`, `game/includes/game_clock.php`): game day +1, clock set to 06:00, energy full. Always 06:00, whatever the bedtime.
- Nap (`game_nap`): +40% of max energy for 2 game hours. No limit per day. No surcharge.
- Tired: from 22:00 every action costs +10% energy per hour started (22:00 = +10%, 05:00 = +80%). Never blocks.

## 2. What the pilot showed (30 bots, 30 game days)

- Naps: 4,318 naps against 800 sleeps. About 5 naps per bot per day. One day holds about 3 energy bars, not 1.
- Late bed: a gnome that stays up past 06:00 and then sleeps wakes at the 06:00 it already passed. 4 bot-days with sleep shorter than 0 minutes, 44 with under 2 hours. Full energy each time.

## 3. Proposed rules (NOT chosen; kept for the record)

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

## 6. Questions (answered 2026-12-11: 1 = shrinking naps 40%, 20%, 10%; 2 = keep the 06:00 wake and give less energy for a short night)

1. Nap limit: 1 per day, 2 per day, or shrinking naps (40%, 20%, 10%)?
2. Late bed: wake at bedtime + 6 hours (above), or keep 06:00 wake and give less energy for a short night?
