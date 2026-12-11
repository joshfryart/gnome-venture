# Game findings from the bot harness

Found while building the harness and in the pilot (run `pilot`, 30 bots x 30 game days, commit in `out/pilot/meta.json`). Nothing here is fixed. Each item says how sure it is.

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

### 5. Sleeping after 06:00 sets the gnome's clock back

- What: `game_sleep()` (`game/includes/game_clock.php` line 131) always sets `game_day + 1` and minute 06:00. A gnome that stays up past 06:00 without sleeping (minute 1800 or more on the same game day) and then sleeps lands on the 06:00 it has already passed: the sleep costs no game time (or less than none) and fills its energy.
- Seen: `out/pilot/w01/days.csv`, bot 14 (fighter, uncaring, seed 1014), day 9: 2 sleeps, `bed_minutes` -30. In the pilot 4 bot-days have negative `bed_minutes` and 44 more have a night's sleep of under 2 hours (uncaring bots going to bed between 04:00 and 05:40), each waking with full energy.
- Price paid: the tired surcharge on actions after 22:00 (10% per hour, by 05:00 it is +80%).
- Sure: the clock arithmetic yes. Whether it matters is a design call.

### 6. Naps have no limit

- What: `game_nap()` (`game/includes/game_clock.php` line 149) gives 40% of full energy for 2 game hours, any number of times a day, with no surcharge. A bot with nothing it can afford naps and goes on.
- Seen: about 5 naps per bot per game day in the pilot against 1 sleep (`sleep:home_nap`, `sleep:bench_nap` in `coverage.csv`; columns `naps` and `energy_gained` in `days.csv`). A day holds far more energy than one bar.
- Sure: yes as a fact of the rules; whether it is wanted is a design call. It shapes every energy number in the bot data.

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
